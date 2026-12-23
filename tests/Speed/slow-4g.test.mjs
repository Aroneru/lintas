// @vitest-environment node
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { connect, createServer } from 'node:net';
import { setImmediate as nextTurn } from 'node:timers/promises';
import { afterEach, expect, it } from 'vite-plus/test';
import { slow4g } from './slow-4g.mjs';

const PORT = 8099;
const file = randomBytes(147_000);

/** @type {(() => void)[]} */
const cleanUp = [];

afterEach(() => cleanUp.splice(0).forEach((clean) => clean()));

/** @param {(socket: import('node:net').Socket) => void} answer */
async function serve(answer) {
    const server = createServer((socket) => {
        socket.on('error', () => {}).once('data', () => answer(socket));
    });
    server.listen(0, '127.0.0.1');
    await once(server, 'listening');
    const line = slow4g({ [PORT]: server.address().port });
    cleanUp.push(
        () => line.close(),
        () => server.close(),
    );
}

async function download() {
    const socket = connect(PORT, '127.0.0.1');
    cleanUp.push(() => socket.destroy());
    socket.write('a request');

    const parts = [];
    for await (const part of socket) {
        parts.push(part);
    }

    return Buffer.concat(parts);
}

it('keeps a file in order', async () => {
    // Each piece fills one packet and leaves a tiny one, which is on the line
    // so briefly that it could overtake the full one.
    await serve(async (socket) => {
        for (let at = 0; at < file.length; at += 1470) {
            socket.write(file.subarray(at, at + 1470));
            await nextTurn();
        }
        socket.end();
    });

    const received = await download();

    expect(received.length).toBe(file.length);
    expect(received.equals(file)).toBe(true);
}, 30_000);

it('delivers everything, also when the server hangs up long before', async () => {
    await serve((socket) => socket.end(file));

    // The line needs almost three seconds for these.
    const files = await Promise.all(Array.from({ length: 4 }, download));

    expect(files.map((received) => received.length)).toEqual(
        files.map(() => file.length),
    );
}, 30_000);
