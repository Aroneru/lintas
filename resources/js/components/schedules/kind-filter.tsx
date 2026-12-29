import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { number } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Rule } from '@/schedules/types';

/** How many problems of each kind there are, and a way to see only those. */
export function KindFilter({
    kinds,
    chosen,
    hrefOf,
}: {
    kinds: { rule: Rule; count: number }[];
    /** Empty for all. */
    chosen: Rule | '';
    hrefOf: (kind: Rule | '') => NonNullable<InertiaLinkProps['href']>;
}) {
    const all = kinds.reduce((sum, { count }) => sum + count, 0);

    return (
        <nav aria-label={t('problems.kinds')}>
            <ul className="-mx-2.5 grid grid-cols-2 gap-x-2 text-sm sm:grid-cols-3 lg:grid-cols-1">
                {[{ rule: '' as const, count: all }, ...kinds].map(
                    ({ rule, count }) => (
                        <li key={rule}>
                            <Link
                                href={hrefOf(rule)}
                                preserveState
                                preserveScroll
                                aria-current={rule === chosen || undefined}
                                className="flex h-full min-h-9 items-center justify-between gap-3 rounded-md px-2.5 py-1.5 -outline-offset-2 hover:bg-accent hover:text-accent-foreground aria-[current=true]:bg-accent aria-[current=true]:font-semibold aria-[current=true]:text-accent-foreground pointer-coarse:min-h-11"
                            >
                                {rule === ''
                                    ? t('problems.all')
                                    : t(`problems.${rule}`)}{' '}
                                <span className="tabular-nums">
                                    {number(count)}
                                </span>
                            </Link>
                        </li>
                    ),
                )}
            </ul>
        </nav>
    );
}
