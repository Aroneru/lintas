import en from '@lang/en.json';
import id from '@lang/id.json';
import type { Locale } from '@/lib/i18n';
import { setMessages } from '@/lib/i18n';

const texts = { id, en };

/**
 * For the server, which draws pages in every language. React draws a whole page
 * in one go, so call this right before that and nobody gets the language of
 * another visitor. Browsers only download their own language, id.ts or en.ts.
 */
export function setLanguage(locale: Locale): void {
    setMessages(locale, texts[locale]);
}
