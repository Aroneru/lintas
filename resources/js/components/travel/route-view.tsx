import { ZoomIn } from 'lucide-react';
import { useEffect, useState } from 'react';
import { MapArea } from '@/components/map/map-area';
import { Button } from '@/components/ui/button';
import { distance } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { RouteMap } from '@/map/route-map';
import type { Tiles } from '@/map/types';
import type { Route, RouteStep } from '@/travel/types';

const loadMap = () =>
    import('@/map/route-map').then(({ RouteMap }) => RouteMap);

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
                <MapArea
                    load={loadMap}
                    tiles={tiles}
                    map={map}
                    onReady={setMap}
                    texts={{
                        label: t('travel.route_map', { from, to }),
                        hint: t('travel.route_keyboard_hint'),
                        whole: t('travel.route_whole'),
                        failed: t('travel.route_failed'),
                        tilesFailed: t('travel.route_tiles_failed'),
                    }}
                    className="h-80 md:h-96"
                />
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
