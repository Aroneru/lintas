import type messages from '@lang/id.json';

/**
 * Translations for React. PHP reads the same files through `__()`, so a text
 * is written once per language. `resources/js/i18n/id.ts` or `en.ts` runs
 * before the app and loads the language of the current page.
 */
export type MessageKey = keyof typeof messages;
export type Locale = 'id' | 'en';

type Values = Record<string, string | number>;

let currentLocale: Locale = 'id';
let currentMessages: Partial<Record<MessageKey, string>> = {};

export function setMessages(
    locale: Locale,
    texts: Record<MessageKey, string>,
): void {
    currentLocale = locale;
    currentMessages = texts;
}

export function locale(): Locale {
    return currentLocale;
}

const fill = (text: string, values: Values): string =>
    text.replace(/:([a-z][a-zA-Z_]*)/g, (placeholder, name: string) =>
        name in values ? String(values[name]) : placeholder,
    );

/** How each language writes 1,234.5. */
const marks: Record<Locale, { thousands: string; decimal: string }> = {
    id: { thousands: '.', decimal: ',' },
    en: { thousands: ',', decimal: '.' },
};

/**
 * A number the way people write it in the language of the page, with at most
 * this many decimals. Written here and not with the browser's own number
 * formats: the first of those takes a slow phone a fifth of a second to make.
 */
export function number(value: number, decimals = 1): string {
    const { thousands, decimal } = marks[currentLocale];
    const size = Math.abs(value);
    const written = String(size);
    // Rounded from the number as it is written, like the browser does: 0.15
    // becomes 0.2, although the computer keeps it as 0.1499…
    const units = Math.round(
        written.includes('e')
            ? size * 10 ** decimals
            : Number(`${written}e${decimals}`),
    );
    const digits = String(units).padStart(decimals + 1, '0');
    const whole = digits.slice(0, digits.length - decimals);
    const fraction = digits.slice(digits.length - decimals).replace(/0+$/, '');

    return (
        (value < 0 ? '-' : '') +
        whole.replace(/\B(?=(\d{3})+$)/g, thousands) +
        (fraction ? decimal + fraction : '')
    );
}

/** The text for a key, with `:name` placeholders filled in. */
export function t(key: MessageKey, values: Values = {}): string {
    return fill(currentMessages[key] ?? key, values);
}

/**
 * The text for a key that depends on a number. A `|` separates singular and
 * plural. Indonesian has one form for both, so it needs no `|`.
 */
export function tn(
    key: MessageKey,
    count: number,
    values: Values = {},
): string {
    const [one, many = one] = (currentMessages[key] ?? key).split('|');

    return fill(count === 1 ? one : many, {
        count: number(count, 0),
        ...values,
    });
}
