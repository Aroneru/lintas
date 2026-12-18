import { Maximize, TriangleAlert } from 'lucide-react';
import { useEffect, useEffectEvent, useId, useRef, useState } from 'react';
import { Legend } from '@/components/map/legend';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import type { CampusMap } from '@/map/campus-map';
import type { Selection, Tiles } from '@/map/types';

/**
 * The place on the page where the map goes. Leaflet is downloaded after the
 * page shows, so the list of places can be used right away.
 */
export function MapView({
    label,
    tiles,
    map,
    onReady,
    onSelect,
}: {
    label: string;
    tiles: Tiles;
    map: CampusMap | null;
    onReady: (map: CampusMap | null) => void;
    onSelect: (selection: Selection | null) => void;
}) {
    const id = useId();
    const element = useRef<HTMLDivElement>(null);
    const [failed, setFailed] = useState(false);
    const [tilesFailed, setTilesFailed] = useState(false);
    const ready = useEffectEvent(onReady);
    const select = useEffectEvent(onSelect);

    useEffect(() => {
        let created: CampusMap | null = null;
        let left = false;

        import('@/map/campus-map')
            .then(({ CampusMap }) => {
                if (!left && element.current) {
                    created = new CampusMap(element.current, {
                        tiles,
                        onSelect: (selection) => select(selection),
                        onTilesFailed: setTilesFailed,
                    });
                    ready(created);
                }
            })
            .catch(() => setFailed(true));

        return () => {
            left = true;
            ready(null);
            created?.remove();
        };
    }, [tiles]);

    return (
        <section aria-label={label} className="absolute inset-0 isolate">
            <div
                ref={element}
                role="application"
                aria-label={label}
                aria-describedby={`${id}-hint`}
                className="absolute inset-0"
            />
            <p id={`${id}-hint`} className="sr-only">
                {t('map.keyboard_hint')}
            </p>

            {!map && (
                <p className="absolute inset-0 grid place-content-center bg-muted p-6 text-center text-muted-foreground">
                    {failed ? t('map.failed') : t('map.loading')}
                </p>
            )}

            {map && (
                <div className="pointer-events-none absolute top-2.5 right-14 left-2.5 z-[1001] flex flex-wrap items-start gap-2 *:pointer-events-auto pointer-coarse:right-16">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => map.showWholeCampus()}
                    >
                        <Maximize aria-hidden />
                        {t('map.whole_campus')}
                    </Button>
                    <Legend />
                    <div role="status" className="basis-full">
                        {tilesFailed && (
                            <p className="flex max-w-md items-start gap-2 rounded-md border border-warning-border bg-warning px-3 py-2 text-sm text-warning-foreground">
                                <TriangleAlert
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden
                                />
                                <span>
                                    {t('map.tiles_failed')}{' '}
                                    <button
                                        type="button"
                                        className="font-medium underline"
                                        onClick={() => map.retryTiles()}
                                    >
                                        {t('map.retry')}
                                    </button>
                                </span>
                            </p>
                        )}
                    </div>
                </div>
            )}
        </section>
    );
}
