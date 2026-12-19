import { connect, createServer } from 'node:net';

/**
 * A slow mobile connection between the browser and servers on this computer.
 * The numbers are Lighthouse's "slow 4G". Lighthouse itself only calculates how
 * long that would take and leaves out some scripts, so it also called pages
 * fast that stayed empty for three seconds.
 */
const ROUND_TRIP_MS = 150;
const DOWNLOAD_KBPS = 1638.4;
const UPLOAD_KBPS = 675;

/** To look up the address, connect and agree on encryption: DNS, TCP, TLS. */
const CONNECT_MS = 3 * ROUND_TRIP_MS;

const PACKET_BYTES = 1460;

/** One way over the line. Connections share it, they send a packet in turn. */
class Way {
    /** @type {Map<import('node:net').Socket, Buffer[]>} */
    waiting = new Map();
    freeAt = 0;

    /** @param {number} kbps */
    constructor(kbps) {
        this.msPerByte = 8 / kbps;
    }

    /**
     * @param {import('node:net').Socket} receiver
     * @param {Buffer} data
     */
    send(receiver, data) {
        const wasIdle = this.waiting.size === 0;
        const packets = this.waiting.get(receiver) ?? [];
        for (let at = 0; at < data.length; at += PACKET_BYTES) {
            packets.push(data.subarray(at, at + PACKET_BYTES));
        }
        this.waiting.set(receiver, packets);

        if (wasIdle) {
            this.freeAt = Math.max(this.freeAt, performance.now());
            this.next();
        }
    }

    next() {
        const [first] = this.waiting;
        if (!first) {
            return;
        }

        const [receiver, packets] = first;
        const packet = /** @type {Buffer} */ (packets.shift());
        this.waiting.delete(receiver);
        if (packets.length > 0) {
            this.waiting.set(receiver, packets);
        }

        this.freeAt += packet.length * this.msPerByte;
        const wait = this.freeAt - performance.now();
        setTimeout(
            () => !receiver.destroyed && receiver.write(packet),
            wait + ROUND_TRIP_MS / 2,
        );

        // Timers aren't exact, so send the next one right away when it is late.
        if (wait > 1) {
            setTimeout(() => this.next(), wait);
        } else {
            this.next();
        }
    }
}

/**
 * @param {Record<number, number>} ports Where the browser connects => the server behind it
 */
export function slow4g(ports) {
    const down = new Way(DOWNLOAD_KBPS);
    const up = new Way(UPLOAD_KBPS);

    const servers = Object.entries(ports).map(([port, target]) => {
        let open = 0;

        return createServer({ noDelay: true }, (browser) => {
            // A server on the internet needs one connection for everything. This
            // one needs more, but only the first may cost time.
            const ready = new Promise((resolve) =>
                setTimeout(resolve, open++ === 0 ? CONNECT_MS : 0),
            );
            const server = connect({
                port: target,
                host: '127.0.0.1',
                noDelay: true,
            });

            browser.on('data', async (data) => {
                await ready;
                up.send(server, data);
            });
            server.on('data', (data) => down.send(browser, data));

            browser
                .on('error', () => {})
                .on('close', () => {
                    open--;
                    server.destroy();
                });
            // What it sent is still on its way.
            server
                .on('error', () => {})
                .on('close', () => setTimeout(() => browser.destroy(), 2000));
        }).listen(Number(port), '127.0.0.1');
    });

    return { close: () => servers.forEach((server) => server.close()) };
}
