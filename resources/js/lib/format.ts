import { locale, t } from '@/lib/i18n';

/** A number the way people write it in the language of the page. */
export const number = (value: number, decimals = 1): string =>
    value.toLocaleString(locale(), { maximumFractionDigits: decimals });

/** Buildings in square metres, zones and campuses in hectares. */
export const area = (squareMetres: number): string =>
    squareMetres < 10_000
        ? t('map.m2', { area: number(squareMetres, 0) })
        : t('map.ha', { area: number(squareMetres / 10_000) });
