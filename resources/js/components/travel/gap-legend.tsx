import { t } from '@/lib/i18n';
import { LIMITS } from '@/travel/level';

/** What the colors and marks in the table mean. */
export function GapLegend() {
    const [any, two, free] = LIMITS;
    const levels = [
        t('travel.level_1', { until: any }),
        t('travel.level_2', { from: any + 1, until: two }),
        t('travel.level_3', { from: two + 1, until: free }),
        t('travel.level_4', { from: free + 1 }),
    ];

    return (
        <div className="space-y-2 text-sm">
            <ul className="grid gap-x-6 gap-y-1.5 sm:grid-cols-2">
                {levels.map((text, index) => (
                    <li key={text} className="flex items-center gap-2">
                        <span
                            aria-hidden
                            className="gap-cell"
                            data-level={index + 1}
                        />
                        {text}
                    </li>
                ))}
            </ul>
            <p className="max-w-prose text-muted-foreground">
                {t('travel.level_note')}
            </p>
            <ul className="flex flex-wrap gap-x-6 gap-y-1.5">
                {(['measured', 'manual', 'missing'] as const).map((origin) => (
                    <li key={origin} className="flex items-center gap-2">
                        <span
                            aria-hidden
                            className="gap-cell"
                            data-origin={origin}
                        >
                            {origin === 'missing' && '?'}
                        </span>
                        {origin === 'missing'
                            ? t('travel.missing')
                            : t(`travel.origin_${origin}`)}
                    </li>
                ))}
            </ul>
        </div>
    );
}
