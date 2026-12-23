import { useDeferredValue, useState } from 'react';
import { Field } from '@/components/field';
import { PlaceLink } from '@/components/map/place-link';
import { Input } from '@/components/ui/input';
import { area } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { groupByZone, search } from '@/map/search';
import type { Group } from '@/map/search';
import type { Building, Places, Selection } from '@/map/types';

/** The color under the mouse is a bit wider than the text. */
const row =
    '-mx-2 flex min-h-8 items-center gap-2 rounded-md px-2 py-1 text-sm hover:bg-accent pointer-coarse:min-h-11';

/** Every place of a campus by zone. Everything on the map can be found here. */
export function PlaceList({
    campus,
    places,
    text,
    onText,
    onSelect,
}: {
    campus: string;
    places: Places;
    text: string;
    onText: (text: string) => void;
    onSelect: (place: Selection) => void;
}) {
    // Typing stays smooth while the list catches up.
    const shown = useDeferredValue(text);
    const groups = search(groupByZone(places), shown);
    const searching = shown.trim() !== '';
    const found = groups.reduce(
        (total, { zone, named }) => total + named.length + (zone ? 1 : 0),
        0,
    );

    return (
        <div className="space-y-4">
            <search>
                <Field label={t('map.search')}>
                    {(control) => (
                        <Input
                            {...control}
                            type="search"
                            value={text}
                            onChange={(event) => onText(event.target.value)}
                            autoComplete="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            enterKeyHint="search"
                        />
                    )}
                </Field>
            </search>

            <p
                role="status"
                className={cn(
                    'text-sm text-muted-foreground',
                    !searching && 'sr-only',
                )}
            >
                {searching &&
                    (found === 0
                        ? t('map.none_found', { search: shown.trim() })
                        : tn('map.found', found))}
            </p>

            {groups.map((group, index) => (
                <ZoneGroup
                    key={group.zone?.id ?? 'rest'}
                    campus={campus}
                    group={group}
                    rooms={places.rooms}
                    searching={searching}
                    onSelect={onSelect}
                    className={cn(
                        // The browser skips the layout of groups that are out
                        // of sight. The first ones always are in sight.
                        index > 3 &&
                            '[contain-intrinsic-size:auto_none_auto_12rem] [content-visibility:auto]',
                    )}
                />
            ))}
        </div>
    );
}

function ZoneGroup({
    campus,
    group: { zone, named, unnamed },
    rooms,
    searching,
    onSelect,
    className,
}: {
    campus: string;
    group: Group;
    rooms: Places['rooms'];
    searching: boolean;
    onSelect: (place: Selection) => void;
    className?: string;
}) {
    return (
        <section className={cn('-mx-2 px-2', className)}>
            <h3 className="border-b pb-1">
                {zone ? (
                    <PlaceLink
                        campus={campus}
                        place={{ type: 'zone', id: zone.id }}
                        onSelect={onSelect}
                        className={cn(row, 'font-medium')}
                    >
                        <span className="plate">{zone.code}</span>
                        {zone.name}
                    </PlaceLink>
                ) : (
                    <span
                        className={cn(row, 'font-medium hover:bg-transparent')}
                    >
                        {t('map.outside_zones')}
                    </span>
                )}
            </h3>

            {named.length > 0 && (
                <ul className="pt-1">
                    {named.map((building) => (
                        <li key={building.id}>
                            <PlaceLink
                                campus={campus}
                                place={{ type: 'building', id: building.id }}
                                onSelect={onSelect}
                                className={row}
                            >
                                {building.code && (
                                    <span className="plate">
                                        {building.code}
                                    </span>
                                )}
                                <span className="min-w-0 flex-1">
                                    {building.name}
                                </span>
                                {building.id in rooms && (
                                    <span className="text-muted-foreground">
                                        {tn('rooms.count', rooms[building.id])}
                                    </span>
                                )}
                            </PlaceLink>
                        </li>
                    ))}
                </ul>
            )}

            {named.length === 0 && !searching && (
                <p className="pt-2 text-sm text-muted-foreground">
                    {t('map.no_buildings')}
                </p>
            )}

            {unnamed.length > 0 && (
                <Unnamed
                    campus={campus}
                    buildings={unnamed}
                    onSelect={onSelect}
                />
            )}
        </section>
    );
}

/** Most buildings in OpenStreetMap have no name. They only show on request. */
function Unnamed({
    campus,
    buildings,
    onSelect,
}: {
    campus: string;
    buildings: Building[];
    onSelect: (place: Selection) => void;
}) {
    const [open, setOpen] = useState(false);

    return (
        <details
            className="pt-1 text-sm"
            onToggle={(event) => setOpen(event.currentTarget.open)}
        >
            <summary className="-mx-2 cursor-pointer rounded-md px-2 py-1 text-muted-foreground hover:bg-accent pointer-coarse:py-3">
                {tn('map.unnamed_count', buildings.length)}
            </summary>
            {open && (
                <ul>
                    {buildings.map((building) => (
                        <li key={building.id}>
                            <PlaceLink
                                campus={campus}
                                place={{ type: 'building', id: building.id }}
                                onSelect={onSelect}
                                className={row}
                            >
                                {t('map.unnamed_item', {
                                    area: area(building.area_m2),
                                })}
                            </PlaceLink>
                        </li>
                    ))}
                </ul>
            )}
        </details>
    );
}
