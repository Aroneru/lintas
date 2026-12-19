import { locale, t } from '@/lib/i18n';

/** A number the way people write it in the language of the page. */
export const number = (value: number, decimals = 1): string =>
    value.toLocaleString(locale(), { maximumFractionDigits: decimals });

// Always Jakarta time, also for someone who looks from somewhere else.
const jakarta = () =>
    new Intl.DateTimeFormat(locale(), {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Jakarta',
    });

/** Such as "21 Des 2026, 07.00". */
export const moment = (at: string): string => jakarta().format(new Date(at));

/** Two moments, such as "21 Des 2026, 07.00 - 17.30". */
export const period = (from: string, until: string): string =>
    jakarta().formatRange(new Date(from), new Date(until));

/** Buildings in square metres, zones and campuses in hectares. */
export const area = (squareMetres: number): string =>
    squareMetres < 10_000
        ? t('map.m2', { area: number(squareMetres, 0) })
        : t('map.ha', { area: number(squareMetres / 10_000) });
