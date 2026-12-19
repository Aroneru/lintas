import { readFileSync } from 'node:fs';

/**
 * The most JavaScript a page may load before people can use it, compressed.
 * From docs/spec.md: students open these pages on phones, often with a slow
 * connection. The map library isn't counted, because it comes after the page.
 *
 * Run "npm run build" first, then "npm run size".
 */
const LIMIT = '200 kB';

const manifest = JSON.parse(
    readFileSync(new URL('public/build/manifest.json', import.meta.url)),
);

/** A file and what it needs right away. What is loaded later isn't included. */
function filesOf(name, found = new Set()) {
    const { file, imports = [] } = manifest[name];

    if (!found.has(file)) {
        found.add(file);
        imports.forEach((other) => filesOf(other, found));
    }

    return found;
}

const always = [
    ...filesOf('resources/js/app.tsx'),
    ...filesOf('resources/js/i18n/id.ts'),
];

export default Object.keys(manifest)
    .filter((name) => name.startsWith('resources/js/pages/'))
    .map((name) => ({
        name: name.replace(/^resources\/js\/pages\/|\.tsx$/g, ''),
        path: [...new Set([...always, ...filesOf(name)])].map(
            (file) => `public/build/${file}`,
        ),
        limit: LIMIT,
        gzip: true,
    }));
