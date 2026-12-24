import { describe, expect, it } from 'vite-plus/test';
import { level } from '@/travel/level';

describe('level', () => {
    it.each([
        // Classes of one, two and three credits end 10, 20 and 30 minutes
        // before the next hour.
        [5, 1],
        [10, 1],
        [11, 2],
        [20, 2],
        [21, 3],
        // One free hour after a class of two credits.
        [80, 3],
        [81, 4],
    ])('puts %i minutes in level %i', (minutes, expected) => {
        expect(level(minutes)).toBe(expected);
    });
});
