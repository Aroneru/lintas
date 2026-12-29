import { Maximize } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { TilesFailed } from '@/components/map/tiles-failed';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { MapOptions } from '@/map/base-map';
import type { PageMap } from '@/map/page-map';
import type { Tiles } from '@/map/types';

type Props<M extends PageMap> = {
    /** Gets the kind of map. Always the same function, or it loads again. */
    load: () => Promise<new (element: HTMLElement, options: MapOptions) => M>;
    tiles: Tiles;
    /** Null until it has loaded. */
    map: M | null;
    onReady: (map: M | null) => void;
    texts: {
        /** What this is a map of. */
        label: string;
        /** For people with a keyboard. */
        hint: string;
        /** On the button that shows everything. */
        whole: string;
        /** What still works without the map, or without its background. */
        failed: string;
        tilesFailed: string;
    };
    /**
     * A drawing of what the map is about, for until it is ready. It also stays
     * when the map can't load. The address of a picture.
     */
    preview?: string;
    /** Its height. The place is kept free, so nothing moves when it loads. */
    className: string;
};

/** The place for a map that is one part of a page. */
export function MapArea<M extends PageMap>({
    load,
    tiles,
    map,
    onReady,
    texts,
    preview,
    className,
}: Props<M>) {
    const id = useId();
    const element = useRef<HTMLDivElement>(null);
    const [failed, setFailed] = useState(false);
    const [tilesFailed, setTilesFailed] = useState(false);

    useEffect(() => {
        const place = element.current;
        let created: M | null = null;
        let left = false;

        const create = () =>
            load()
                .then((Map) => {
                    if (!left && place) {
                        created = new Map(place, {
                            tiles,
                            onTilesFailed: setTilesFailed,
                        });
                        onReady(created);
                    }
                })
                .catch(() => setFailed(true));

        // On a phone a map can be far down the page. Many people never get
        // there, and then need no map library and no tiles.
        const near = new IntersectionObserver(
            (entries) => {
                if (entries.some(({ isIntersecting }) => isIntersecting)) {
                    near.disconnect();
                    void create();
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
    }, [load, tiles, onReady]);

    return (
        <div className="space-y-1.5">
            <div
                className={cn(
                    'relative isolate overflow-hidden rounded-md border bg-muted',
                    className,
                )}
            >
                <div
                    ref={element}
                    role="application"
                    aria-label={texts.label}
                    aria-describedby={`${id}-hint`}
                    className="absolute inset-0"
                />
                <p id={`${id}-hint`} className="sr-only">
                    {texts.hint}
                </p>

                {map ? (
                    <div className="pointer-events-none absolute top-2.5 right-14 left-2.5 z-[1001] flex flex-col items-start gap-2 *:pointer-events-auto pointer-coarse:right-16">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => map.showAll()}
                        >
                            <Maximize aria-hidden />
                            {texts.whole}
                        </Button>
                        <div role="status">
                            {tilesFailed && (
                                <TilesFailed onRetry={() => map.retryTiles()}>
                                    {texts.tilesFailed}
                                </TilesFailed>
                            )}
                        </div>
                    </div>
                ) : (
                    <>
                        {preview && (
                            // The dark theme turns it around, like the tiles.
                            <img
                                src={preview}
                                alt=""
                                className="absolute inset-0 size-full dark:hue-rotate-180 dark:invert"
                            />
                        )}
                        <p className="absolute top-2.5 left-2.5 rounded-md border bg-background px-3 py-1.5 text-sm text-muted-foreground">
                            {failed ? texts.failed : t('map.loading')}
                        </p>
                    </>
                )}
            </div>
            <p className="hidden text-sm text-muted-foreground pointer-coarse:block">
                {t('map.fingers')}
            </p>
        </div>
    );
}
