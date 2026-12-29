/**
 * Measures how fast key pages open, with the limits in lighthouserc.cjs. It
 * needs the app as on a server, because the development server is too slow,
 * and the tiles from this file, because OpenStreetMap's own aren't there for
 * automatic tests. docs/setup.md explains how to start it.
 *
 * Don't use the computer for anything else meanwhile.
 */
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { existsSync, readdirSync, readFileSync, rmSync } from 'node:fs';
import { createServer } from 'node:http';
import { middle, phoneSlowdown } from './phone.mjs';
import { slow4g } from './slow-4g.mjs';

const app = process.env.SPEED_URL ?? 'http://127.0.0.1:8080';
const reports = 'storage/framework/testing/lighthouse';

// The browser uses the first port, a slow connection leads to the second one.
const APP = [8081, Number(new URL(app).port)];
const TILES = [8090, 8091];
const tileServer = `http://127.0.0.1:${TILES[0]}`;

/** Logs in like a browser would, and returns the cookies. */
async function logIn(email, password) {
    const cookies = new Map();
    const request = async (path, options = {}) => {
        const response = await fetch(app + path, {
            redirect: 'manual',
            ...options,
            headers: {
                ...options.headers,
                Cookie: [...cookies].map((pair) => pair.join('=')).join('; '),
            },
        });
        for (const cookie of response.headers.getSetCookie()) {
            const [name, ...value] = cookie.split(';')[0].split('=');
            cookies.set(name, value.join('='));
        }

        return response;
    };

    await request('/login');
    const answer = await request('/login', {
        method: 'POST',
        headers: {
            'X-XSRF-TOKEN': decodeURIComponent(cookies.get('XSRF-TOKEN')),
        },
        body: new URLSearchParams({ email, password }),
    });

    if (!answer.headers.get('location')?.endsWith('/dashboard')) {
        throw new Error(`Couldn't log in as ${email} at ${app}.`);
    }

    return [...cookies].map((pair) => pair.join('=')).join('; ');
}

/** @returns {Promise<string>} */
async function read(path, cookie) {
    const page = await fetch(app + path, { headers: { Cookie: cookie } });

    return page.text();
}

/** Without this the numbers would mean nothing. */
async function check(path, cookie, expected, advice) {
    if (!(await read(path, cookie)).includes(expected)) {
        throw new Error(`${app}${path}: ${advice}`);
    }
}

/** The page of the invented schedule, as soon as its problems are there. */
async function schedule(cookie) {
    const name = 'Jadwal contoh (data sintetis)';
    const list = await read('/schedules', cookie);
    const link = list.match(/href="(\/schedules\/\d+)"[^>]*>Jadwal contoh/);

    if (!link) {
        throw new Error(
            `${app}/schedules: "${name}" is missing, run "php artisan lintas:seed" first.`,
        );
    }

    // A worker looks for them after the data was put in.
    for (let seconds = 0; seconds < 60; seconds++) {
        if (/\d+ masalah di \d+ kelas/.test(await read(link[1], cookie))) {
            return link[1];
        }

        await new Promise((done) => setTimeout(done, 1000));
    }

    throw new Error(`${app}${link[1]}: nothing checks it, see "worker".`);
}

/** The page of a trip. Zones have other numbers in every database. */
async function trip(from, to, cookie) {
    const places = await read('/travel', cookie);
    const zones = [from, to].map((name) => {
        const option = places.match(`<option value="(\\d+)">${name}\\b`);

        if (!option) {
            throw new Error(
                `${app}/travel: "${name}" is missing, run "php artisan lintas:seed" first.`,
            );
        }

        return option[1];
    });

    return `/travel/${zones.join('/')}`;
}

async function lhci(command, env = {}) {
    const [status] = await once(
        // A fixed command without input from outside, so a shell is safe.
        spawn(`npx --yes @lhci/cli@0.18.0 ${command}`, {
            shell: true,
            stdio: 'inherit',
            env: { ...process.env, ...env },
        }),
        'exit',
    );

    return status === 0;
}

// One invented picture for every tile, as heavy as a real one.
const tile = readFileSync(new URL('tile.png', import.meta.url));
const tiles = createServer((_, response) => {
    response.writeHead(200, { 'Content-Type': 'image/png' }).end(tile);
});
tiles.listen(TILES[1], '127.0.0.1');
const connection = slow4g(Object.fromEntries([APP, TILES]));

const student = await logIn('mahasiswa@example.test', 'password');
const scheduler = await logIn('penjadwal@example.test', 'password');
await check(
    '/map/dramaga',
    student,
    `<link rel="preconnect" href="${tileServer}">`,
    `start the app with MAP_TILE_URL=${tileServer}/{z}/{x}/{y}.png first.`,
);
await check(
    '/dashboard',
    student,
    'data-server-rendered="true"',
    "the server didn't draw this page, look at the log of the app.",
);
rmSync('.lighthouseci', { recursive: true, force: true });
rmSync(reports, { recursive: true, force: true });

/**
 * Lighthouse measures the processor before every run, in the browser that it
 * tests with. Each run is slowed down by what these measurements so far say.
 */
const scores = [];
const saved = () =>
    new Set(
        existsSync('.lighthouseci')
            ? readdirSync('.lighthouseci').filter((name) =>
                  /^lhr-[\d-]+\.json$/.test(name),
              )
            : [],
    );

/** One run of one page. */
async function run(path, cookie) {
    const before = saved();
    const factor = scores.length ? phoneSlowdown(middle(scores)) : 4;
    console.log(`\n${path}: the phone is ${factor} times slower.`);
    const done = await lhci('collect --additive', {
        LIGHTHOUSE_URLS: `http://127.0.0.1:${APP[0]}${path}`,
        LIGHTHOUSE_COOKIE: cookie,
        LIGHTHOUSE_SLOWDOWN: String(factor),
    });
    for (const name of saved().difference(before)) {
        const report = readFileSync(`.lighthouseci/${name}`, 'utf8');
        scores.push(JSON.parse(report).environment.benchmarkIndex);
    }

    return done;
}

// A first run that doesn't count, for the first measurement.
let measured = await run('/login');
rmSync('.lighthouseci', { recursive: true, force: true });

// The pages take turns, so that a slow moment of the computer doesn't fall
// on all three runs of one page.
const problems = await schedule(scheduler);
const pages = [
    ['/login'],
    ['/dashboard', student],
    ['/rooms', student],
    ['/map/dramaga', student],
    ['/travel', student],
    [await trip('FEM', 'Cilibende', student), student],
    [problems, scheduler],
    [`${problems}/moves`, scheduler],
];
for (let round = 0; round < 3 && measured; round++) {
    for (const [path, cookie] of pages) {
        measured = measured && (await run(path, cookie));
    }
}
console.log(
    `\nThis computer scored ${Math.round(middle(scores))}: ${scores.join(', ')}.`,
);
const fastEnough = measured && (await lhci('assert'));

await lhci('upload');
connection.close();
tiles.close();
console.log(`\nThe reports are in ${reports}.`);
process.exit(fastEnough ? 0 : 1);
