/**
 * Compresses the built files as small as possible, once. The web server sends
 * these, because doing it for every visitor would take too long.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { brotliCompressSync } from 'node:zlib';

const folder = 'public/build/assets';

for (const name of readdirSync(folder)) {
    if (/\.(css|js)$/.test(name)) {
        const content = readFileSync(`${folder}/${name}`);
        writeFileSync(`${folder}/${name}.br`, brotliCompressSync(content));
    }
}
