import { Head, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import {
    useDeferredValue,
    useEffect,
    useImperativeHandle,
    useRef,
    useState,
} from 'react';
import { CampusLine } from '@/components/campus-line';
import { CampusFacts } from '@/components/map/campus-facts';
import { MapView } from '@/components/map/map-view';
import { BuildingDetails, ZoneDetails } from '@/components/map/place-details';
import { PlaceForm } from '@/components/map/place-form';
import type { Subject } from '@/components/map/place-form';
import { PlaceList } from '@/components/map/place-list';
import { placeUrl } from '@/components/map/place-link';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useArrive } from '@/hooks/use-arrive';
import { number } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { CampusMap } from '@/map/campus-map';
import { findBuilding, findZone, readSelection } from '@/map/selection';
import type { Campus, CampusStop, Places, Selection, Tiles } from '@/map/types';
import { map as mapRoute } from '@/routes';

type Props = {
    campuses: CampusStop[];
    campus: Campus;
    tiles: Tiles;
    /** The address of a drawing of the campus, for until the map is ready. */
    preview: string;
    /** Follows a moment after the page. */
    places?: Places;
};

export default function MapPage({
    campuses,
    campus,
    tiles,
    preview,
    places,
}: Props) {
    const { url } = usePage();
    const [map, setMap] = useState<CampusMap | null>(null);
    const panel = useRef<PanelHandle>(null);
    const selection = readSelection(url);
    // The list next to the map is long. React makes it in small steps, so
    // that a slow phone keeps reacting meanwhile. The map gets them at once.
    const listed = useDeferredValue(places);

    useEffect(() => map?.showCampus(campus), [map, campus]);

    useEffect(() => {
        if (places) {
            map?.showPlaces(places);
        }
    }, [map, places]);

    useEffect(() => map?.select(selection), [map, places, selection]);

    const select = (place: Selection | null) => {
        panel.current?.remember();
        router.push({
            url: placeUrl(campus.code, place),
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <div className="flex flex-col lg:h-0 lg:min-h-[34rem] lg:grow">
            <Head title={campus.name} />

            <div className="border-b px-4 py-2 sm:px-6">
                <CampusLine campuses={campuses} current={campus.code} />
                <p className="text-xs text-muted-foreground">
                    {t('map.line_note')}
                </p>
            </div>

            <div className="flex flex-col lg:grid lg:min-h-0 lg:flex-1 lg:grid-cols-[minmax(20rem,24rem)_minmax(0,1fr)] lg:grid-rows-[minmax(0,1fr)]">
                <div className="p-4 sm:px-6 lg:overflow-y-auto lg:overscroll-contain lg:border-r">
                    <Panel
                        key={campus.code}
                        ref={panel}
                        campus={campus}
                        places={listed}
                        map={map}
                        selection={selection}
                        onSelect={select}
                    />
                </div>
                <div
                    id="campus-map"
                    className="relative order-first h-[45svh] min-h-64 border-b lg:order-none lg:h-auto lg:border-b-0"
                >
                    <MapView
                        label={t('map.region_label', { campus: campus.name })}
                        tiles={tiles}
                        preview={preview}
                        map={map}
                        onReady={setMap}
                        onSelect={select}
                    />
                </div>
            </div>
        </div>
    );
}

MapPage.layout = () => ({
    breadcrumbs: [{ title: t('nav.map'), href: mapRoute() }],
});

/** What someone is working on. An id of null means something new. */
type Task =
    | { kind: 'campus' }
    | { kind: 'zone' | 'building'; id: number | null };

/** What someone typed and opened in the list of a campus. */
type List = { search: string; opened: string | null };

type PanelHandle = {
    /**
     * Keeps the list with the current address. The browser's back button
     * builds the page again, and the list then starts as it was.
     */
    remember: () => void;
};

/** Next to the map: the list of places, one place, or a form. */
function Panel({
    ref,
    campus,
    places,
    map,
    selection,
    onSelect,
}: {
    ref: React.Ref<PanelHandle>;
    campus: Campus;
    places?: Places;
    map: CampusMap | null;
    selection: Selection | null;
    onSelect: (place: Selection | null) => void;
}) {
    const { can } = usePage().props.auth;
    const [task, setTask] = useState<Task | null>(null);
    const [attempt, setAttempt] = useState(0);
    const listKey = `list-${campus.code}`;
    const [before] = useState(
        () => router.restore(listKey) as List | undefined,
    );
    const [search, setSearch] = useState(before?.search ?? '');
    const opened = useRef(before?.opened ?? null);
    const arriving = useRef(before !== undefined);

    useImperativeHandle(ref, () => ({
        remember: () =>
            router.remember({ search, opened: opened.current }, listKey),
    }));

    /** For steps inside the panel. Focus follows them, see useArrive. */
    const go = (step: () => void) => {
        arriving.current = true;
        step();
    };

    if (!places) {
        return (
            <>
                <CampusTitle campus={campus} />
                <div className="space-y-3 pt-6" role="status">
                    <span className="sr-only">{t('map.loading_places')}</span>
                    {Array.from({ length: 8 }, (_, index) => (
                        <Skeleton key={index} className="h-7" />
                    ))}
                </div>
            </>
        );
    }

    if (task) {
        const subject = subjectOf(task, campus, places);

        return (
            <PlaceForm
                key={attempt}
                campus={campus.code}
                subject={subject}
                map={map}
                arriving={arriving}
                onClose={() => go(() => setTask(null))}
                onReload={() =>
                    go(() => {
                        const gone =
                            task.kind !== 'campus' &&
                            task.id !== null &&
                            subject.saved === null;

                        if (gone) {
                            setTask(null);
                            onSelect(null);
                        } else {
                            setAttempt(attempt + 1);
                        }
                    })
                }
            />
        );
    }

    const details = {
        campus: campus.code,
        places,
        arriving,
        canEdit: can.editShapes,
        onBack: () => go(() => onSelect(null)),
        onSelect: (place: Selection) => go(() => onSelect(place)),
    };
    const building =
        selection?.type === 'building' && findBuilding(places, selection.id);
    const zone = selection?.type === 'zone' && findZone(places, selection.id);

    if (building) {
        return (
            <BuildingDetails
                key={building.id}
                {...details}
                building={building}
                onEdit={() =>
                    go(() => setTask({ kind: 'building', id: building.id }))
                }
            />
        );
    }

    if (zone) {
        return (
            <ZoneDetails
                key={zone.id}
                {...details}
                zone={zone}
                onEdit={() => go(() => setTask({ kind: 'zone', id: zone.id }))}
            />
        );
    }

    return (
        <Overview
            campus={campus}
            places={places}
            arriving={arriving}
            opened={opened}
            search={search}
            onSearch={setSearch}
            onSelect={(place) => {
                opened.current = `${place.type}-${place.id}`;
                go(() => onSelect(place));
            }}
            onTask={
                can.editShapes ? (next) => go(() => setTask(next)) : undefined
            }
        />
    );
}

function subjectOf(task: Task, campus: Campus, places: Places): Subject {
    switch (task.kind) {
        case 'campus':
            return { kind: 'campus', saved: campus };
        case 'zone':
            return {
                kind: 'zone',
                saved: findZone(places, task.id ?? undefined) ?? null,
            };
        case 'building':
            return {
                kind: 'building',
                saved: findBuilding(places, task.id ?? undefined) ?? null,
            };
    }
}

function CampusTitle({ campus }: { campus: Campus }) {
    return (
        <div className="space-y-1">
            <h1 tabIndex={-1} className="text-xl font-semibold">
                {campus.name}
            </h1>
            <p className="text-sm text-muted-foreground">
                {campus.address}, {campus.city}
            </p>
        </div>
    );
}

function Overview({
    campus,
    places,
    arriving,
    opened,
    search,
    onSearch,
    onSelect,
    onTask,
}: {
    campus: Campus;
    places: Places;
    arriving: React.RefObject<boolean>;
    /** The link that was followed last, so focus can return to it. */
    opened: React.RefObject<string | null>;
    search: string;
    onSearch: (text: string) => void;
    onSelect: (place: Selection) => void;
    /** Left out for people who may not change the map. */
    onTask?: (task: Task) => void;
}) {
    const heading = useRef<HTMLHeadingElement>(null);
    useArrive(
        arriving,
        () => document.getElementById(opened.current ?? '') ?? heading.current,
    );

    return (
        <div className="space-y-4">
            <CampusTitle campus={campus} />
            <p className="text-sm">
                {t('campuses.contents', {
                    buildings: number(places.buildings.length),
                    zones: number(places.zones.length),
                    gates: number(places.gates.length),
                })}
            </p>
            <CampusFacts
                campus={campus}
                onEdit={onTask && (() => onTask({ kind: 'campus' }))}
            />
            <h2 ref={heading} tabIndex={-1} className="sr-only">
                {t('map.places')}
            </h2>
            {onTask && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => onTask({ kind: 'building', id: null })}
                    >
                        <Plus aria-hidden />
                        {t('map.add_building')}
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => onTask({ kind: 'zone', id: null })}
                    >
                        <Plus aria-hidden />
                        {t('map.add_zone')}
                    </Button>
                </div>
            )}
            <PlaceList
                campus={campus.code}
                places={places}
                text={search}
                onText={onSearch}
                onSelect={onSelect}
            />
        </div>
    );
}
