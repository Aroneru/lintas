import { Link } from '@inertiajs/react';
import { ArrowLeft, Pencil, TriangleAlert } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode, RefObject } from 'react';
import BuildingController from '@/actions/App/Http/Controllers/Map/BuildingController';
import ZoneController from '@/actions/App/Http/Controllers/Map/ZoneController';
import { Facts } from '@/components/facts';
import { DeletePlace } from '@/components/map/delete-place';
import { PlaceLink } from '@/components/map/place-link';
import { Button } from '@/components/ui/button';
import { useArrive } from '@/hooks/use-arrive';
import { area } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { findZone } from '@/map/selection';
import type {
    Building,
    Places,
    Selection,
    ShapeSource,
    Zone,
} from '@/map/types';
import { index as roomList } from '@/routes/rooms';

type Shared = {
    campus: string;
    places: Places;
    /** See useArrive. */
    arriving: RefObject<boolean>;
    canEdit: boolean;
    onBack: () => void;
    onEdit: () => void;
    onSelect: (place: Selection) => void;
};

const source = (value: ShapeSource): string => t(`map.source_${value}`);

export function BuildingDetails({
    building,
    ...shared
}: Shared & { building: Building }) {
    const { campus, places, onSelect } = shared;
    const zone = findZone(places, building.zone_id);
    const rooms = places.rooms[building.id];
    const name = building.name ?? building.code ?? t('map.unnamed');

    return (
        <Details
            {...shared}
            title={name}
            code={building.code}
            remove={
                <DeletePlace
                    button={t('buildings.delete')}
                    title={t('buildings.delete_title', { name })}
                    note={t('buildings.delete_note')}
                    route={BuildingController.destroy(building.id)}
                />
            }
        >
            <Facts
                rows={[
                    {
                        label: t('buildings.other_names'),
                        value: building.other_names,
                    },
                    {
                        label: t('buildings.zone'),
                        value: zone ? (
                            <PlaceLink
                                campus={campus}
                                place={{ type: 'zone', id: zone.id }}
                                onSelect={onSelect}
                                className="underline underline-offset-4"
                            >
                                {zone.name}
                            </PlaceLink>
                        ) : (
                            t('buildings.no_zone')
                        ),
                    },
                    {
                        label: t('buildings.rooms'),
                        value: rooms ? (
                            <Link
                                href={roomList({
                                    query: { building: building.id },
                                })}
                                className="underline underline-offset-4"
                            >
                                {tn('rooms.count', rooms)}
                            </Link>
                        ) : (
                            t('buildings.no_rooms')
                        ),
                    },
                    { label: t('buildings.levels'), value: building.levels },
                    { label: t('map.area'), value: area(building.area_m2) },
                    {
                        label: t('map.shape_source'),
                        value: source(building.shape_source),
                    },
                ]}
            />
        </Details>
    );
}

export function ZoneDetails({ zone, ...shared }: Shared & { zone: Zone }) {
    const { campus, places, onSelect } = shared;
    const buildings = places.buildings.filter(
        (building) => building.zone_id === zone.id,
    );
    const named = buildings.filter((building) => building.name);
    const unnamed = buildings.length - named.length;

    return (
        <Details
            {...shared}
            title={zone.name}
            code={zone.code}
            remove={
                <DeletePlace
                    button={t('zones.delete')}
                    title={t('zones.delete_title', { name: zone.name })}
                    note={t('zones.delete_note')}
                    route={ZoneController.destroy(zone.id)}
                />
            }
        >
            <p className="text-sm text-muted-foreground">{t('zones.about')}</p>
            {zone.shape_source === 'estimate' && (
                <p className="flex items-start gap-2 rounded-md border border-warning-border bg-warning px-3 py-2 text-sm text-warning-foreground">
                    <TriangleAlert
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden
                    />
                    {t('zones.estimate_note')}
                </p>
            )}
            <Facts
                rows={[
                    { label: t('map.area'), value: area(zone.area_m2) },
                    {
                        label: t('map.shape_source'),
                        value: source(zone.shape_source),
                    },
                    {
                        label: t('zones.buildings'),
                        value: (
                            <ul className="space-y-1 pt-1">
                                {named.map((building) => (
                                    <li key={building.id}>
                                        <PlaceLink
                                            campus={campus}
                                            place={{
                                                type: 'building',
                                                id: building.id,
                                            }}
                                            onSelect={onSelect}
                                            className="underline underline-offset-4"
                                        >
                                            {building.name}
                                        </PlaceLink>
                                    </li>
                                ))}
                                {(unnamed > 0 || named.length === 0) && (
                                    <li>{tn('map.unnamed_count', unnamed)}</li>
                                )}
                            </ul>
                        ),
                    },
                ]}
            />
        </Details>
    );
}

function Details({
    title,
    code,
    arriving,
    canEdit,
    remove,
    onBack,
    onEdit,
    children,
}: Shared & {
    title: string;
    code?: string;
    remove: ReactNode;
    children: ReactNode;
}) {
    const heading = useRef<HTMLHeadingElement>(null);
    useArrive(arriving, () => heading.current);

    return (
        <article className="space-y-3">
            <Button
                variant="ghost"
                size="sm"
                className="-ml-2"
                onClick={onBack}
            >
                <ArrowLeft aria-hidden />
                {t('map.back_to_list')}
            </Button>
            <h2
                ref={heading}
                tabIndex={-1}
                className="flex flex-wrap items-center gap-2 text-lg font-semibold"
            >
                {code && <span className="plate">{code}</span>}
                {title !== code && title}
            </h2>
            {children}
            {canEdit && (
                <div className="flex flex-wrap gap-2 pt-1">
                    <Button variant="secondary" size="sm" onClick={onEdit}>
                        <Pencil aria-hidden />
                        {t('common.edit')}
                    </Button>
                    {remove}
                </div>
            )}
        </article>
    );
}
