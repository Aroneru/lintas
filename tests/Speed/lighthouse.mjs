/**
 * Measures how fast key pages open, with the limits in lighthouserc.cjs.
 * Start the app as on a server first, the development server is too slow:
 *
 *   docker compose --profile app up -d --build --wait
 *   npm run lighthouse
 *
 * Don't use the computer for anything else meanwhile.
 */
import { spawnSync } from 'node:child_process';
import { rmSync } from 'node:fs';
import { slowdown } from './phone.mjs';

const base = process.env.SPEED_URL ?? 'http://127.0.0.1:8080';
const reports = 'storage/framework/testing/lighthouse';

/** Logs in like a browser would, and returns the cookies. */
async function logIn(email, password) {
    const cookies = new Map();
    const request = async (path, options = {}) => {
        const response = await fetch(base + path, {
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
        throw new Error(`Couldn't log in as ${email} at ${base}.`);
    }

    return [...cookies].map((pair) => pair.join('=')).join('; ');
}

function lhci(command, env = {}) {
    const { status } = spawnSync(
        `npx --yes @lhci/cli@0.18.0 ${command}`,
        // A fixed command without input from outside, so a shell is safe.
        {
            shell: true,
            stdio: 'inherit',
            env: { ...process.env, LIGHTHOUSE_SLOWDOWN, ...env },
        },
    );

    return status === 0;
}

const urls = (...paths) => paths.map((path) => base + path).join(' ');
const student = await logIn('mahasiswa@example.test', 'password');
const LIGHTHOUSE_SLOWDOWN = String(await slowdown());

rmSync('.lighthouseci', { recursive: true, force: true });
rmSync(reports, { recursive: true, force: true });

const measured =
    lhci('collect --additive', { LIGHTHOUSE_URLS: urls('/login') }) &&
    lhci('collect --additive', {
        LIGHTHOUSE_URLS: urls('/dashboard', '/rooms', '/map/dramaga'),
        LIGHTHOUSE_COOKIE: student,
    });
const fastEnough = measured && lhci('assert');

lhci('upload');
console.log(`\nThe reports are in ${reports}.`);
process.exit(fastEnough ? 0 : 1);
