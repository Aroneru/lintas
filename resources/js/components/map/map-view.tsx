import { Maximize } from 'lucide-react';
import { useEffect, useEffectEvent, useId, useRef, useState } from 'react';
import { Legend } from '@/components/map/legend';
import { Notice } from '@/components/notice';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import type { CampusMap } from '@/map/campus-map';
import type { Selection, Tiles } from '@/map/types';

const loadMap = () => import('@/map/campus-map');

// Already while React is busy with the page. MapView handles failures. The
// server draws the rest of the page, Leaflet only works in a browser.
if (!import.meta.env.SSR) {
    void loadMap().catch(() => {});
}

/** The place on the page where the map goes. */
export function MapView({
    label,
    tiles,
    preview,
    map,
    onReady,
    onSelect,
}: {
    label: string;
    tiles: Tiles;
    /** A drawing of the campus, for until the map is ready. */
    preview: string;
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

        loadMap()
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
                <div className="absolute inset-0 bg-muted">
                    {/* Comes with the page, while the map needs seconds on a
                        slow phone. It stays when the map can't load. The
                        dark theme turns it around, like the map's tiles. */}
                    <img
                        src={preview}
                        alt=""
                        fetchPriority="high"
                        className="size-full p-4 dark:hue-rotate-180 dark:invert"
                    />
                    <p className="absolute top-2.5 right-2.5 left-2.5 w-fit rounded-md border bg-background px-3 py-1.5 text-sm text-muted-foreground">
                        {failed ? t('map.failed') : t('map.loading')}
                    </p>
                </div>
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
                            <Notice className="max-w-md">
                                {t('map.tiles_failed')}{' '}
                                <button
                                    type="button"
                                    className="font-medium underline"
                                    onClick={() => map.retryTiles()}
                                >
                                    {t('map.retry')}
                                </button>
                            </Notice>
                        )}
                    </div>
                </div>
            )}
        </section>
    );
}
