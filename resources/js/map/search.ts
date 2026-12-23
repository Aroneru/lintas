import type { Building, Places, Zone } from '@/map/types';

export type Group = {
    /** Null for buildings outside every zone. */
    zone: Zone | null;
    named: Building[];
    unnamed: Building[];
};

/** "Café" and "cafe" are the same to someone who searches. */
const plain = (text: string): string =>
    text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

const hasName = (building: Building): boolean =>
    Boolean(building.name ?? building.code);

export function groupByZone({ zones, buildings }: Places): Group[] {
    const empty = (zone: Zone | null): Group => ({
        zone,
        named: [],
        unnamed: [],
    });
    const groups = new Map(zones.map((zone) => [zone.id, empty(zone)]));
    const rest = empty(null);

    for (const building of buildings) {
        const group = groups.get(building.zone_id ?? 0) ?? rest;
        group[hasName(building) ? 'named' : 'unnamed'].push(building);
    }

    const hasRest = rest.named.length + rest.unnamed.length > 0;

    return [...groups.values(), ...(hasRest ? [rest] : [])];
}

/**
 * Keeps the buildings that match every word, in their own name or in that of
 * their zone. A zone that matches keeps all its buildings.
 */
export function search(groups: Group[], text: string): Group[] {
    const words = plain(text).split(/\s+/).filter(Boolean);

    if (words.length === 0) {
        return groups;
    }

    return groups.flatMap((group) => {
        const zoneText = plain(`${group.zone?.code} ${group.zone?.name}`);
        const zoneMatches =
            group.zone !== null &&
            words.every((word) => zoneText.includes(word));

        const named = zoneMatches
            ? group.named
            : group.named.filter((building) => {
                  const { name = '', code = '', other_names = '' } = building;
                  const own = plain(`${name} ${code} ${other_names}`);

                  return words.every(
                      (word) =>
                          own.includes(word) ||
                          (group.zone !== null && zoneText.includes(word)),
                  );
              });

        return zoneMatches || named.length > 0
            ? [{ zone: group.zone, named, unnamed: [] }]
            : [];
    });
}
