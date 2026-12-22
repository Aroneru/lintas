// @vitest-environment node
import { describe, expect, it } from 'vite-plus/test';
import { outlineOf } from '@/map/outline';
import type { Building } from '@/map/types';

describe('the outline of a place', () => {
    it('is read from its text, once', () => {
        const building = {
            id: 1,
            shape: '{"type":"Polygon","coordinates":[[[106.8,-6.6],[106.9,-6.6],[106.8,-6.5],[106.8,-6.6]]]}',
        } as Building;

        expect(outlineOf(building)).toEqual({
            type: 'Polygon',
            coordinates: [
                [
                    [106.8, -6.6],
                    [106.9, -6.6],
                    [106.8, -6.5],
                    [106.8, -6.6],
                ],
            ],
        });
        expect(outlineOf(building)).toBe(outlineOf(building));
    });
});
