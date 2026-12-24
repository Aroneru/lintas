import { locale, number, t } from '@/lib/i18n';

export { number };

const jakartaFormats = new Map<string, Intl.DateTimeFormat>();

/**
 * Always Jakarta time, also for someone who looks from somewhere else. Making
 * a format takes long and using one is quick, so there is one per language.
 */
function jakarta(): Intl.DateTimeFormat {
    const language = locale();
    let format = jakartaFormats.get(language);

    if (!format) {
        format = new Intl.DateTimeFormat(language, {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: 'Asia/Jakarta',
        });
        jakartaFormats.set(language, format);
    }

    return format;
}

/** Such as "21 Des 2026, 07.00". */
export const moment = (at: string): string => jakarta().format(new Date(at));

/** Two moments, such as "21 Des 2026 07.00–17.30". */
export const period = (from: string, until: string): string =>
    jakarta().formatRange(new Date(from), new Date(until));

/** Buildings in square metres, zones and campuses in hectares. */
export const area = (squareMetres: number): string =>
    squareMetres < 10_000
        ? t('map.m2', { area: number(squareMetres, 0) })
        : t('map.ha', { area: number(squareMetres / 10_000) });

/** Up to a kilometre in steps of ten metres: nobody can tell more exactly. */
export const distance = (metres: number): string => {
    const rounded = Math.max(10, Math.round(metres / 10) * 10);

    return rounded < 1000
        ? t('map.m', { m: rounded })
        : t('map.km', { km: number(metres / 1000) });
};

/** Such as "Senin, Rabu dan Jumat". */
export const list = (parts: string[]): string =>
    parts.length > 1
        ? `${parts.slice(0, -1).join(', ')} ${t('common.and')} ${parts.at(-1)}`
        : parts.join('');
