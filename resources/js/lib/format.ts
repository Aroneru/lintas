import { locale, number, t } from '@/lib/i18n';
import type { Locale } from '@/lib/i18n';

export { number };

/** Always seven hours ahead of UTC, without summer time. */
const JAKARTA = 7 * 60 * 60 * 1000;

const MONTHS: Record<Locale, string> = {
    id: 'Jan Feb Mar Apr Mei Jun Jul Agu Sep Okt Nov Des',
    en: 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec',
};

/**
 * The day and the time in Jakarta, also for someone who looks from somewhere
 * else. Written here and not with the browser's own date formats: the server
 * draws every page first, and its formats use other spaces than Chrome's. React
 * then takes the page for a wrong one and draws it all over again.
 */
function jakarta(at: string): [day: string, time: string] {
    const date = new Date(Date.parse(at) + JAKARTA);
    const month = MONTHS[locale()].split(' ')[date.getUTCMonth()];
    const day = date.getUTCDate();
    const year = date.getUTCFullYear();
    const hour = date.getUTCHours();
    const twoDigits = (value: number) => String(value).padStart(2, '0');
    const minute = twoDigits(date.getUTCMinutes());

    return locale() === 'id'
        ? [`${day} ${month} ${year}`, `${twoDigits(hour)}.${minute}`]
        : [
              `${month} ${day}, ${year}`,
              `${hour % 12 || 12}:${minute} ${hour < 12 ? 'AM' : 'PM'}`,
          ];
}

/** Such as "21 Des 2026, 07.00". */
export const moment = (at: string): string => jakarta(at).join(', ');

/** Two moments, such as "21 Des 2026, 07.00–17.30". */
export function period(from: string, until: string): string {
    const [day, start] = jakarta(from);
    const [lastDay, end] = jakarta(until);

    if (day !== lastDay) {
        return `${moment(from)} – ${moment(until)}`;
    }

    return `${day}, ${start}${locale() === 'id' ? '–' : ' – '}${end}`;
}

/** A date without a time, such as "18 Agu 2026" for 2026-08-18. */
export const day = (date: string): string =>
    jakarta(`${date}T12:00:00+07:00`)[0];

/** From one date until another, such as "5 Okt 2026 – 17 Okt 2026". */
export const days = (from: string, until: string): string =>
    from === until ? day(from) : `${day(from)} – ${day(until)}`;

/** A time of the day: "15:50" or minutes since midnight, as "15.50". */
export function clock(at: string | number): string {
    const time =
        typeof at === 'string'
            ? at
            : [Math.floor(at / 60), at % 60]
                  .map((part) => String(part).padStart(2, '0'))
                  .join(':');

    return locale() === 'id' ? time.replace(':', '.') : time;
}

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

/** Such as "Senin, Rabu dan Jumat", or with "atau" as the last word. */
export const list = (parts: string[], word = t('common.and')): string =>
    parts.length > 1
        ? `${parts.slice(0, -1).join(', ')} ${word} ${parts.at(-1)}`
        : parts.join('');
