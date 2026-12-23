import { ListTree } from 'lucide-react';
import type { SVGProps } from 'react';
import { t } from '@/lib/i18n';

/** What the lines and fills mean. The same looks as in map/styles.ts. */
const entries: { label: () => string; look: SVGProps<SVGRectElement> }[] = [
    {
        label: () => t('map.legend_campus'),
        look: { stroke: 'var(--map-campus)', strokeWidth: 3, fill: 'none' },
    },
    {
        label: () => t('map.legend_zone'),
        look: {
            stroke: 'var(--map-zone)',
            strokeWidth: 2,
            strokeDasharray: '6 3',
            fill: 'var(--map-zone)',
            fillOpacity: 0.08,
        },
    },
    {
        label: () => t('map.legend_estimate'),
        look: {
            stroke: 'var(--map-zone)',
            strokeWidth: 3,
            strokeDasharray: '1 5',
            strokeLinecap: 'round',
            fill: 'var(--map-zone)',
            fillOpacity: 0.08,
        },
    },
    {
        label: () => t('map.legend_rooms'),
        look: {
            stroke: 'var(--map-rooms)',
            strokeWidth: 1.5,
            fill: 'var(--map-rooms-fill)',
            fillOpacity: 0.7,
        },
    },
    {
        label: () => t('map.legend_building'),
        look: {
            stroke: 'var(--map-building)',
            fill: 'var(--map-building-fill)',
            fillOpacity: 0.45,
        },
    },
    {
        label: () => t('map.legend_selected'),
        look: {
            stroke: 'var(--map-selected)',
            strokeWidth: 3,
            fill: 'var(--map-selected-fill)',
            fillOpacity: 0.75,
        },
    },
];

export function Legend() {
    return (
        <details className="max-w-full rounded-md border border-input bg-background text-sm open:pb-2">
            <summary className="flex h-7.5 cursor-pointer items-center gap-1.5 rounded-md px-3 font-medium hover:bg-accent pointer-coarse:h-10.5">
                <ListTree className="size-4" aria-hidden />
                {t('map.legend')}
            </summary>
            <ul className="space-y-1.5 px-3 pt-1.5">
                {entries.map(({ label, look }) => (
                    <li key={label()} className="flex items-center gap-2.5">
                        <svg
                            viewBox="0 0 28 18"
                            className="h-[18px] w-7 shrink-0"
                            aria-hidden
                        >
                            <rect
                                x="2"
                                y="2"
                                width="24"
                                height="14"
                                {...look}
                            />
                        </svg>
                        {label()}
                    </li>
                ))}
                <li className="flex items-center gap-2.5">
                    <svg
                        viewBox="0 0 28 18"
                        className="h-[18px] w-7 shrink-0"
                        aria-hidden
                    >
                        <circle
                            cx="14"
                            cy="9"
                            r="5"
                            strokeWidth="2"
                            stroke="var(--map-gate)"
                            fill="var(--map-gate-fill)"
                        />
                    </svg>
                    {t('map.legend_gate')}
                </li>
            </ul>
        </details>
    );
}
