// @vitest-environment node
import { describe, expect, it } from 'vite-plus/test';
import { readShape, writeShape } from '@/map/shape-text';

const ring = [
    [106.72, -6.55],
    [106.73, -6.55],
    [106.73, -6.56],
    [106.72, -6.55],
];
const polygon = { type: 'Polygon', coordinates: [ring] };
const text = (value: unknown) => JSON.stringify(value);

describe('readShape', () => {
    it('reads a polygon, alone or the way other map tools copy it', () => {
        const feature = { type: 'Feature', properties: {}, geometry: polygon };

        for (const value of [
            polygon,
            feature,
            { type: 'FeatureCollection', features: [feature] },
        ]) {
            expect(readShape(text(value))).toEqual({ shape: polygon });
        }
    });

    it('keeps holes and several parts', () => {
        const shape = {
            type: 'MultiPolygon',
            coordinates: [[ring, ring], [ring]],
        };

        expect(readShape(text(shape))).toEqual({ shape });
    });

    it('closes an outline that is still open, and drops the height', () => {
        const open = ring.slice(0, 3).map((point) => [...point, 190]);

        expect(
            readShape(text({ type: 'Polygon', coordinates: [open] })),
        ).toEqual({ shape: polygon });
    });

    it.each([
        ['nothing', '', 'shapes.not_json'],
        ['a missing bracket', '{"type": "Polygon"', 'shapes.not_json'],
        [
            'a point',
            text({ type: 'Point', coordinates: [1, 2] }),
            'shapes.incomplete',
        ],
        ['a number', '12', 'shapes.incomplete'],
        [
            'two corners',
            text({ type: 'Polygon', coordinates: [ring.slice(0, 2)] }),
            'shapes.incomplete',
        ],
        [
            'words',
            text({
                type: 'Polygon',
                coordinates: [
                    [
                        ['a', 'b'],
                        ['c', 'd'],
                        ['e', 'f'],
                    ],
                ],
            }),
            'shapes.incomplete',
        ],
        [
            'two features',
            text({ type: 'FeatureCollection', features: [polygon, polygon] }),
            'shapes.one_place',
        ],
        [
            'latitude first',
            text({
                type: 'Polygon',
                coordinates: [ring.map(([x, y]) => [y, x])],
            }),
            'shapes.swapped',
        ],
        [
            'another country',
            text({
                type: 'Polygon',
                coordinates: [ring.map(([x, y]) => [x - 100, y + 50])],
            }),
            'shapes.outside_indonesia',
        ],
        [
            'too many points',
            text({
                type: 'Polygon',
                coordinates: [Array(2001).fill([106.7, -6.5])],
            }),
            'shapes.too_many_points',
        ],
    ])('says what is wrong with %s', (_, value, message) => {
        expect(readShape(value)).toEqual({ error: message });
    });
});

describe('writeShape', () => {
    it('writes one point per line, and one part as a simple polygon', () => {
        const written = writeShape({
            type: 'MultiPolygon',
            coordinates: [[ring]],
        });

        expect(written.split('\n')).toContain('      [106.72, -6.55],');
        expect(JSON.parse(written)).toEqual(polygon);
    });

    it('can be read back', () => {
        const shape = {
            type: 'MultiPolygon',
            coordinates: [[ring], [ring]],
        } as const;

        expect(readShape(writeShape(structuredClone(shape) as never))).toEqual({
            shape,
        });
    });
});
