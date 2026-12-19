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
import { readFileSync, rmSync } from 'node:fs';
import { createServer } from 'node:http';
import { slowdown } from './phone.mjs';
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

/** Without this the numbers would mean nothing. */
async function check(path, cookie, expected, advice) {
    const page = await fetch(app + path, { headers: { Cookie: cookie } });

    if (!(await page.text()).includes(expected)) {
        throw new Error(`${app}${path}: ${advice}`);
    }
}

async function lhci(command, env = {}) {
    const [status] = await once(
        // A fixed command without input from outside, so a shell is safe.
        spawn(`npx --yes @lhci/cli@0.18.0 ${command}`, {
            shell: true,
            stdio: 'inherit',
            env: { ...process.env, LIGHTHOUSE_SLOWDOWN, ...env },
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

const urls = (...paths) =>
    paths.map((path) => `http://127.0.0.1:${APP[0]}${path}`).join(' ');
const student = await logIn('mahasiswa@example.test', 'password');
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
const LIGHTHOUSE_SLOWDOWN = String(await slowdown());

rmSync('.lighthouseci', { recursive: true, force: true });
rmSync(reports, { recursive: true, force: true });

const measured =
    (await lhci('collect --additive', { LIGHTHOUSE_URLS: urls('/login') })) &&
    (await lhci('collect --additive', {
        LIGHTHOUSE_URLS: urls('/dashboard', '/rooms', '/map/dramaga'),
        LIGHTHOUSE_COOKIE: student,
    }));
const fastEnough = measured && (await lhci('assert'));

await lhci('upload');
connection.close();
tiles.close();
console.log(`\nThe reports are in ${reports}.`);
process.exit(fastEnough ? 0 : 1);
