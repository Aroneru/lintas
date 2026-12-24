import { clock, list } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import type { PeakHours } from '@/travel/types';

/** Such as "Senin sampai Jumat, 06.30–08.30 dan 15.30–18.30". */
export function peakHours({
    peak_days: days,
    peak_periods: periods,
}: PeakHours): string | null {
    if (days.length === 0 || periods.length === 0) {
        return null;
    }

    return `${daysInWords(days)}, ${list(periods.map(hours))}`;
}

/** Such as "06.30–08.30". */
export const hours = ({
    from,
    until,
}: PeakHours['peak_periods'][number]): string =>
    `${clock(from)}–${clock(until)}`;

/** Such as "Senin sampai Jumat", or "Senin, Rabu dan Jumat". */
export function daysInWords(days: number[]): string {
    const names = days.map((day) => t(`day.${day}` as MessageKey));
    const inARow = days.every((day, index) => day === days[0] + index);

    return inARow && days.length > 2
        ? t('travel.days_range', { from: names[0], until: names.at(-1)! })
        : list(names);
}
