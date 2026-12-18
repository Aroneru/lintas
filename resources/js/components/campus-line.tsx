import { Link } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { number } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { CampusStop } from '@/map/types';
import { map } from '@/routes';

/** "Kampus IPB Dramaga" is Dramaga to everyone who studies there. */
const shortName = (name: string): string =>
    name.replace(/^Kampus IPB\s+/, '').replace(/\s*\(.*\)$/, '');

/**
 * All campuses as stops on one line, with the distance between them. How far
 * apart they are is the reason this app exists.
 */
export function CampusLine({
    campuses,
    current,
    className,
}: {
    campuses: CampusStop[];
    /** The code of the campus that the page shows now. */
    current?: string;
    className?: string;
}) {
    const currentStop = useRef<HTMLAnchorElement>(null);

    // On a phone the line is wider than the screen.
    useEffect(() => {
        currentStop.current?.scrollIntoView({
            block: 'nearest',
            inline: 'center',
        });
    }, [current]);

    return (
        <nav
            aria-label={t('map.choose_campus')}
            className={cn('overflow-x-auto', className)}
        >
            <ol className="flex min-w-max">
                {campuses.map(({ code, name, next_km }) => (
                    <li
                        key={code}
                        className="group/stop relative min-w-36 flex-1 last:min-w-0 last:flex-none"
                    >
                        <Link
                            ref={code === current ? currentStop : undefined}
                            href={map(code)}
                            preserveState
                            preserveScroll
                            aria-current={code === current ? 'page' : undefined}
                            className="group/link relative z-10 grid justify-items-start gap-1 rounded-md py-2 pr-2 text-sm hover:underline aria-[current]:font-semibold pointer-coarse:py-3"
                        >
                            <span
                                aria-hidden
                                className="size-4 rounded-full border-[3px] border-primary bg-background group-aria-[current]/link:bg-primary group-aria-[current]/link:ring-4 group-aria-[current]/link:ring-primary/25"
                            />
                            {shortName(name)}
                        </Link>

                        {next_km !== null && (
                            <span className="pointer-events-none absolute top-2 right-0 left-4 flex h-4 items-center gap-2 text-xs text-muted-foreground tabular-nums before:h-[3px] before:flex-1 before:bg-primary/35 after:h-[3px] after:flex-1 after:bg-primary/35 pointer-coarse:top-3">
                                <span aria-hidden>
                                    {t('map.km', { km: number(next_km) })}
                                </span>
                                <span className="sr-only">
                                    {t('map.km_to_next', {
                                        km: number(next_km),
                                    })}
                                </span>
                            </span>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}
