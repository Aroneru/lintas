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
        count: count.toLocaleString(currentLocale),
        ...values,
    });
}
