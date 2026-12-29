import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vite-plus/test';
import { movesPreview } from '@/map/moves-preview';
import type { MoveLine, MovePlace } from '@/schedules/types';

const place = (name: string, ...at: [number, number]): MovePlace => ({
    name: `IPB ${name}`,
    short: name,
    at,
});

const dramaga = place('Dramaga', -6.55527, 106.72502);
const cilibende = place('Cilibende', -6.58993, 106.80702);
const baranangsiang = place('Baranangsiang', -6.60111, 106.80686);
const sukabumi = place('Sukabumi', -6.94152, 106.95453);

const line = (
    between: MoveLine['between'],
    [broken, tight, unknown]: [number, number, number],
): MoveLine => ({
    key: between.map(({ short }) => short).join('-'),
    between,
    levels: { broken, tight, unknown },
    shortfall: null,
    far: between[1] === sukabumi,
});

const toCity = line([dramaga, cilibende], [3, 1, 0]);
const inCity = line([cilibende, baranangsiang], [0, 1, 1]);
const across = line([dramaga, baranangsiang], [0, 0, 2]);
const farAway = line([dramaga, sukabumi], [2, 0, 0]);

const START = 'data:image/svg+xml,';

/** The drawing, as a browser reads it from the address of the picture. */
function read(...lines: MoveLine[]): Element {
    const drawing = new DOMParser().parseFromString(
        decodeURIComponent(movesPreview(lines).slice(START.length)),
        'image/svg+xml',
    ).documentElement;

    expect(drawing.tagName).toBe('svg');

    return drawing;
}

const attributes = (drawing: Element, name: string, of = 'path') =>
    [...drawing.querySelectorAll(of)].map((it) => it.getAttribute(name));

/** Every point of a path. */
const pointsOf = (path: Element): [x: number, y: number][] => {
    const numbers = path
        .getAttribute('d')!
        .match(/[\d.]+/g)!
        .map(Number);

    return numbers
        .filter((_, index) => index % 2 === 0)
        .map((x, index) => [x, numbers[index * 2 + 1]]);
};

const BROKEN = '#b3261e';
const TIGHT = '#a87400';
const UNKNOWN = '#4c5f62';

/** The lines themselves, without what lies around them. */
const linesOf = (drawing: Element): Element[] =>
    [...drawing.querySelectorAll('path')].filter((path) =>
        [BROKEN, TIGHT, UNKNOWN].includes(path.getAttribute('stroke')!),
    );

describe('movesPreview', () => {
    it('fits in the address of a picture', () => {
        const address = movesPreview([toCity, inCity]);

        expect(address.startsWith(START)).toBe(true);
        // A "#" would end the address there.
        expect(address).not.toContain('#');
    });

    it('draws each line in the look of its worst move, the worst on top', () => {
        const lines = linesOf(read(toCity, inCity, across));

        expect(lines.map((it) => it.getAttribute('stroke'))).toEqual([
            UNKNOWN,
            TIGHT,
            BROKEN,
        ]);
        // Dots, dashes, and a solid line: nobody needs the color.
        const [dots, dashes, solid] = lines.map((it) =>
            it.getAttribute('stroke-dasharray'),
        );
        expect(dots).not.toBe(dashes);
        expect(solid).toBeNull();
    });

    it('is a map: west is left, north is up, and distances are right', () => {
        const [path] = linesOf(read(line([dramaga, baranangsiang], [1, 0, 0])));
        const points = pointsOf(path);
        const [[west, north], [east, south]] = [points[0], points.at(-1)!];

        expect(west).toBeLessThan(east);
        expect(north).toBeLessThan(south);
        // 9.04 km to the east and 5.07 km to the south, this near the equator.
        expect((east - west) / (south - north)).toBeCloseTo(9.04 / 5.07, 1);
    });

    it('leaves out what is far away, like the first view of the map', () => {
        expect(linesOf(read(toCity, farAway))).toHaveLength(1);
        expect(linesOf(read(farAway))).toHaveLength(1);
    });

    it('draws a ring for two rooms in one zone', () => {
        const drawing = read(line([cilibende, cilibende], [1, 0, 0]));

        expect(attributes(drawing, 'stroke', 'circle')).toContain(BROKEN);
        expect(linesOf(drawing)).toHaveLength(0);
    });

    it('has room for wide lines at its edges', () => {
        for (const lines of [
            [toCity, inCity, across],
            [inCity],
            [line([cilibende, cilibende], [1, 0, 0])],
        ]) {
            const drawing = read(...lines);
            const [left, top, width, height] = drawing
                .getAttribute('viewBox')!
                .split(' ')
                .map(Number);
            expect([left, top]).toEqual([0, 0]);

            const spots = [
                ...[...drawing.querySelectorAll('path')].flatMap(pointsOf),
                ...[...drawing.querySelectorAll('circle')].map(
                    (it): [number, number] => [
                        Number(it.getAttribute('cx')),
                        Number(it.getAttribute('cy')),
                    ],
                ),
            ];
            for (const [x, y] of spots) {
                expect(x).toBeGreaterThan(width * 0.05);
                expect(x).toBeLessThan(width * 0.95);
                expect(y).toBeGreaterThan(height * 0.05);
                expect(y).toBeLessThan(height * 0.95);
            }
        }
    });

    // Browsers count a picture at the size it is shown only if it is at least
    // that large itself.
    it('is larger than any place for a map', () => {
        const drawing = read(toCity);
        const [width, height] = ['width', 'height'].map((side) =>
            Number(drawing.getAttribute(side)),
        );

        expect(Math.max(width, height)).toBeGreaterThanOrEqual(1200);
        expect(Math.min(width, height)).toBeGreaterThanOrEqual(600);
    });

    it('has the colors of the light theme', () => {
        const css = ['app', 'map'].map((name) =>
            readFileSync(`resources/css/${name}.css`, 'utf8'),
        );
        // The light theme comes first in both files.
        const color = (name: string) =>
            css
                .map(
                    (file) => new RegExp(`--${name}: (#\\w+);`).exec(file)?.[1],
                )
                .find(Boolean);
        const drawing = read(toCity, inCity, across);

        expect(new Set(attributes(drawing, 'stroke'))).toEqual(
            new Set(
                [
                    'destructive',
                    'warning-border',
                    'muted-foreground',
                    'map-gate-fill',
                    'map-campus',
                ].map(color),
            ),
        );
    });
});
