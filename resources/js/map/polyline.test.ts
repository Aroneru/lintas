import { describe, expect, it } from 'vite-plus/test';
import { decode } from '@/map/polyline';

describe('decode', () => {
    it('reads the example from the description of the format', () => {
        expect(decode('_p~iF~ps|U_ulLnnqC_mqNvxq`@')).toEqual([
            [38.5, -120.2],
            [40.7, -120.95],
            [43.252, -126.453],
        ]);
    });

    it('reads places south of the equator, up to a metre', () => {
        expect(decode('f_gg@sr{jSVk@?A')).toEqual([
            [-6.5946, 106.80634],
            [-6.59472, 106.80656],
            [-6.59472, 106.80657],
        ]);
    });

    it('has no points for an empty line', () => {
        expect(decode('')).toEqual([]);
    });
});
