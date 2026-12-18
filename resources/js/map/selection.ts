import type { Building, Places, Selection, Zone } from '@/map/types';

/** The chosen place is in the address, so a link opens the same place. */
export function readSelection(url: string): Selection | null {
    const query = new URLSearchParams(url.split('?')[1]);

    for (const type of ['building', 'zone'] as const) {
        const id = Number(query.get(type));

        if (Number.isInteger(id) && id > 0) {
            return { type, id };
        }
    }

    return null;
}

export const findZone = (places: Places, id?: number): Zone | undefined =>
    places.zones.find((zone) => zone.id === id);

export const findBuilding = (
    places: Places,
    id?: number,
): Building | undefined =>
    places.buildings.find((building) => building.id === id);
