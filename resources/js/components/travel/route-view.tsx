import { Maximize, ZoomIn } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { TilesFailed } from '@/components/map/tiles-failed';
import { Button } from '@/components/ui/button';
import { distance } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { RouteMap } from '@/map/route-map';
import type { Tiles } from '@/map/types';
import type { Route, RouteStep } from '@/travel/types';

/** The calculated way from one place to another, in words and on a map. */
export function RouteView({
    routes,
    first,
    from,
    to,
    tiles,
}: {
    /** On foot, by vehicle, or both. */
    routes: Route[];
    /** The one to show first. */
    first: Route['network'];
    /** Names of the places. */
    from: string;
    to: string;
    tiles: Tiles;
}) {
    const [network, setNetwork] = useState(first);
    const [map, setMap] = useState<RouteMap | null>(null);
    const route = routes.find((one) => one.network === network) ?? routes[0];
    const { steps } = route;

    useEffect(() => map?.show(steps, { from, to }), [map, steps, from, to]);

    return (
        <section aria-labelledby="route" className="space-y-3">
            <h2 id="route" className="text-lg font-semibold">
                {t('travel.route')}
            </h2>
            {routes.length > 1 && (
                <Choice
                    routes={routes}
                    chosen={route.network}
                    onChoose={setNetwork}
                />
            )}
            <div className="grid gap-x-6 gap-y-3 md:grid-cols-[17rem_minmax(0,1fr)]">
                <div className="space-y-3">
                    <ol className="text-sm">
                        {steps.map((step, index) => (
                            <li
                                key={index}
                                className="trip-step items-center"
                                data-kind={step.by}
                            >
                                <span>{inWords(step, to)}</span>
                                {steps.length > 1 && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="shrink-0"
                                        disabled={!map}
                                        onClick={() => map?.showStep(index)}
                                    >
                                        <ZoomIn aria-hidden />
                                        {t('travel.route_show')}{' '}
                                        <span className="sr-only">
                                            {t('travel.route_show_step', {
                                                step: inWords(step, to),
                                            })}
                                        </span>
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ol>
                    <p className="text-sm text-muted-foreground">
                        {t(`travel.route_note_${route.network}`)}
                    </p>
                </div>
                <div className="space-y-1.5">
                    <MapArea
                        label={t('travel.route_map', { from, to })}
                        tiles={tiles}
                        map={map}
                        onReady={setMap}
                    />
                    <p className="hidden text-sm text-muted-foreground pointer-coarse:block">
                        {t('travel.route_fingers')}
                    </p>
                </div>
            </div>
        </section>
    );
}

function Choice({
    routes,
    chosen,
    onChoose,
}: {
    routes: Route[];
    chosen: Route['network'];
    onChoose: (network: Route['network']) => void;
}) {
    return (
        <div
            role="group"
            aria-labelledby="route"
            className="inline-flex gap-1 rounded-lg bg-muted p-1 text-sm"
        >
            {routes.map(({ network, steps }) => (
                <button
                    key={network}
                    type="button"
                    aria-pressed={network === chosen}
                    onClick={() => onChoose(network)}
                    className="rounded-md px-3.5 py-1.5 text-muted-foreground hover:bg-accent hover:text-accent-foreground aria-pressed:bg-background aria-pressed:text-foreground aria-pressed:ring-1 aria-pressed:ring-input pointer-coarse:py-2.5"
                >
                    {t(`travel.route_by_${network}`, {
                        distance: distance(
                            steps.reduce((sum, { metres }) => sum + metres, 0),
                        ),
                    })}
                </button>
            ))}
        </div>
    );
}

function inWords({ by, to, metres }: RouteStep, destination: string): string {
    return t(`travel.route_${by}`, {
        distance: distance(metres),
        place: to ?? destination,
    });
}

function MapArea({
    label,
    tiles,
    map,
    onReady,
}: {
    label: string;
    tiles: Tiles;
    map: RouteMap | null;
    onReady: (map: RouteMap | null) => void;
}) {
    const id = useId();
    const element = useRef<HTMLDivElement>(null);
    const [failed, setFailed] = useState(false);
    const [tilesFailed, setTilesFailed] = useState(false);

    useEffect(() => {
        const place = element.current;
        let created: RouteMap | null = null;
        let left = false;

        const load = () =>
            import('@/map/route-map')
                .then(({ RouteMap }) => {
                    if (!left && place) {
                        created = new RouteMap(place, {
                            tiles,
                            onTilesFailed: setTilesFailed,
                        });
                        onReady(created);
                    }
                })
                .catch(() => setFailed(true));

        // On a phone the map is far down the page. Many people never get
        // there, and then need no map library and no tiles.
        const near = new IntersectionObserver(
            (entries) => {
                if (entries.some(({ isIntersecting }) => isIntersecting)) {
                    near.disconnect();
                    void load();
                }
            },
            { rootMargin: '300px' },
        );

        if (place) {
            near.observe(place);
        }

        return () => {
            left = true;
            near.disconnect();
            onReady(null);
            created?.remove();
        };
    }, [tiles, onReady]);

    return (
        <div className="relative isolate h-80 overflow-hidden rounded-md border bg-muted md:h-96">
            <div
                ref={element}
                role="application"
                aria-label={label}
                aria-describedby={`${id}-hint`}
                className="absolute inset-0"
            />
            <p id={`${id}-hint`} className="sr-only">
                {t('travel.route_keyboard_hint')}
            </p>

            {map ? (
                <div className="pointer-events-none absolute top-2.5 right-14 left-2.5 z-[1001] flex flex-col items-start gap-2 *:pointer-events-auto pointer-coarse:right-16">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => map.showAll()}
                    >
                        <Maximize aria-hidden />
                        {t('travel.route_whole')}
                    </Button>
                    <div role="status">
                        {tilesFailed && (
                            <TilesFailed onRetry={() => map.retryTiles()}>
                                {t('travel.route_tiles_failed')}
                            </TilesFailed>
                        )}
                    </div>
                </div>
            ) : (
                <p className="absolute top-2.5 left-2.5 rounded-md border bg-background px-3 py-1.5 text-sm text-muted-foreground">
                    {failed ? t('travel.route_failed') : t('map.loading')}
                </p>
            )}
        </div>
    );
}
