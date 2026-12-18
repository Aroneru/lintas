// @vitest-environment node
import { describe, expect, it } from 'vite-plus/test';
import { groupByZone, search } from '@/map/search';
import type { Building, Places, Shape, Zone } from '@/map/types';

const shape: Shape = { type: 'Polygon', coordinates: [] };
const rest = {
    shape,
    shape_source: 'osm',
    area_m2: 100,
    updated_at: '',
} as const;

const zone = (id: number, code: string, name: string): Zone => ({
    id,
    code,
    name,
    ...rest,
});
const building = (id: number, values: Partial<Building> = {}): Building => ({
    id,
    ...rest,
    ...values,
});

const places: Places = {
    zones: [
        zone(1, 'CCR', 'Common Class Room'),
        zone(2, 'FEM', 'Fakultas Ekonomi dan Manajemen'),
        zone(3, 'GYM', 'Gymnasium'),
    ],
    buildings: [
        building(10, { zone_id: 1, name: 'Common Class Room' }),
        building(11, { zone_id: 2, name: 'Wing 1' }),
        building(12, { zone_id: 2 }),
        building(13, {
            name: 'Graha Widya Wisuda',
            code: 'GWW',
            other_names: 'Auditorium Besar',
        }),
        building(14, { name: 'Café Kampus' }),
        building(15),
    ],
    gates: [],
    rooms: {},
};

const groups = groupByZone(places);

/** The zones and buildings that are left, in a form that is easy to compare. */
const found = (text: string) =>
    search(groups, text).map((group) => [
        group.zone?.code ?? null,
        ...group.named.map((item) => item.id),
    ]);

describe('groupByZone', () => {
    it('puts buildings under their zone, and the rest at the end', () => {
        expect(
            groups.map(({ zone, named, unnamed }) => ({
                zone: zone?.code ?? null,
                named: named.map((item) => item.id),
                unnamed: unnamed.map((item) => item.id),
            })),
        ).toEqual([
            { zone: 'CCR', named: [10], unnamed: [] },
            { zone: 'FEM', named: [11], unnamed: [12] },
            { zone: 'GYM', named: [], unnamed: [] },
            { zone: null, named: [13, 14], unnamed: [15] },
        ]);
    });

    it('has no group for the rest if every building is in a zone', () => {
        expect(
            groupByZone({
                ...places,
                buildings: [building(1, { zone_id: 1 })],
            }),
        ).toHaveLength(3);
    });
});

describe('search', () => {
    it('shows everything when there is nothing to look for', () => {
        expect(search(groups, '   ')).toBe(groups);
    });

    it('finds names, codes and other names, whatever the capitals and accents', () => {
        expect(found('graha')).toEqual([[null, 13]]);
        expect(found('gww')).toEqual([[null, 13]]);
        expect(found('AUDITORIUM')).toEqual([[null, 13]]);
        expect(found('cafe')).toEqual([[null, 14]]);
    });

    it('shows every building of a zone that matches', () => {
        expect(found('manajemen')).toEqual([['FEM', 11]]);
        expect(found('gym')).toEqual([['GYM']]);
    });

    it('looks for every word, also when one is about the zone', () => {
        expect(found('wing fem')).toEqual([['FEM', 11]]);
        expect(found('wing ccr')).toEqual([]);
    });

    it('leaves out buildings without a name', () => {
        expect(search(groups, 'fem').flatMap((group) => group.unnamed)).toEqual(
            [],
        );
    });
});
