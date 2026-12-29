import { beforeEach, describe, expect, it } from 'vite-plus/test';
import en from '@lang/en.json';
import id from '@lang/id.json';
import { setMessages } from '@/lib/i18n';
import {
    countOf,
    lookOf,
    placesInWords,
    troubleInWords,
    worstLevel,
} from '@/schedules/moves';
import type { MoveLine } from '@/schedules/types';

beforeEach(() => setMessages('id', id));

const place = (name: string) => ({
    name,
    short: name,
    at: [-6.6, 106.8] as [number, number],
});

const line = (values: Partial<MoveLine> = {}): MoveLine => ({
    key: 'c1-c4',
    between: [place('Dramaga'), place('Cilibende')],
    levels: { broken: 3, tight: 1, unknown: 0 },
    shortfall: 38,
    far: false,
    ...values,
});

it('counts all moves on a line', () => {
    expect(countOf(line())).toBe(4);
});

it.each([
    ['broken', { broken: 1, tight: 2, unknown: 3 }],
    ['tight', { broken: 0, tight: 2, unknown: 3 }],
    ['unknown', { broken: 0, tight: 0, unknown: 3 }],
] as const)('is as bad as its worst move: %s', (level, levels) => {
    expect(worstLevel(line({ levels }))).toBe(level);
});

it('looks different without its color, and as a wide line too', () => {
    const [broken, tight, unknown] = (
        ['broken', 'tight', 'unknown'] as const
    ).map((level) => lookOf(level, 8));

    expect(broken.dashes).toBeUndefined();
    expect(tight.dashes).not.toBe(unknown.dashes);

    // Round ends reach half a width into the space on both sides.
    const [dot, space] = unknown.dashes!.split(' ').map(Number);
    expect(unknown.cap).toBe('round');
    expect(dot).toBeLessThan(1);
    expect(space).toBeGreaterThan(8 + 3);
    expect(tight.cap).toBe('butt');
});

it('names both places, or the only one', () => {
    expect(placesInWords(line())).toBe('Dramaga – Cilibende');
    expect(
        placesInWords(
            line({ between: [place('Cilibende'), place('Cilibende')] }),
        ),
    ).toBe('Di dalam Cilibende');
});

describe('what is wrong on a line', () => {
    it.each<[string, Partial<MoveLine>, string]>([
        [
            'several moves',
            {},
            '3 melanggar aturan, 1 terlalu mepet, paling banyak kurang 38 menit',
        ],
        [
            'one move',
            { levels: { broken: 1, tight: 0, unknown: 0 } },
            '1 melanggar aturan, kurang 38 menit',
        ],
        [
            'places that are too far apart',
            { levels: { broken: 2, tight: 0, unknown: 0 }, shortfall: null },
            '2 melanggar aturan',
        ],
        [
            'an unknown trip',
            { levels: { broken: 0, tight: 0, unknown: 1 }, shortfall: null },
            '1 belum pasti',
        ],
    ])('for %s', (_, values, words) => {
        expect(troubleInWords(line(values))).toBe(words);
    });

    it('is there in English too', () => {
        setMessages('en', en);

        expect(troubleInWords(line())).toBe(
            '3 break a rule, 1 is too tight, up to 38 minutes short',
        );
    });
});
