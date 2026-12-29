import { expect, it } from 'vite-plus/test';
import { arrange } from '@/map/arrange';
import type { Label } from '@/map/arrange';

const label = (...spots: [x: number, y: number][]): Label => ({
    width: 40,
    height: 20,
    spots: spots.map(([x, y]) => ({ x, y })),
});

it('puts a label at its first spot when there is room', () => {
    expect(arrange([label([0, 0]), label([100, 0])])).toEqual([
        { x: 0, y: 0 },
        { x: 100, y: 0 },
    ]);
});

it('moves a label on to the next spot when another one is there', () => {
    expect(arrange([label([0, 0]), label([10, 5], [10, 30])])).toEqual([
        { x: 0, y: 0 },
        { x: 10, y: 30 },
    ]);
});

it('leaves a label out that has no room anywhere, and only that one', () => {
    expect(
        arrange([label([0, 0]), label([10, 5], [-10, 5]), label([12, 60])]),
    ).toEqual([{ x: 0, y: 0 }, null, { x: 12, y: 60 }]);
});

it('keeps a little room between two labels', () => {
    // They would touch at 40, and read as one name.
    expect(arrange([label([0, 0]), label([41, 0])])).toEqual([
        { x: 0, y: 0 },
        null,
    ]);
    expect(arrange([label([0, 0]), label([44, 0])])[1]).not.toBeNull();
});

it('covers nothing that has to stay in sight', () => {
    const marker = { x: 0, y: 0, width: 14, height: 14 };

    expect(arrange([label([0, 0], [0, 30])], [marker])).toEqual([
        { x: 0, y: 30 },
    ]);
});
