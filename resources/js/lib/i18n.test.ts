import en from '@lang/en.json';
import id from '@lang/id.json';
import { describe, expect, it } from 'vite-plus/test';
import { locale, setMessages, t, tn } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';

const placeholders = (text: string) =>
    [...new Set(text.match(/:[a-z][a-zA-Z_]*/g) ?? [])].sort();

describe('translations', () => {
    it('has the same keys in both languages', () => {
        expect(Object.keys(en).sort()).toEqual(Object.keys(id).sort());
    });

    it('uses the same placeholders in both languages', () => {
        const different = (Object.keys(id) as MessageKey[]).filter(
            (key) =>
                placeholders(id[key]).join() !== placeholders(en[key]).join(),
        );

        expect(different).toEqual([]);
    });

    it('has no empty texts', () => {
        const empty = [...Object.entries(id), ...Object.entries(en)]
            .filter(([, text]) => text.trim() === '')
            .map(([key]) => key);

        expect(empty).toEqual([]);
    });
});

describe('t and tn', () => {
    const load = (language: 'id' | 'en', texts: Record<string, string>) =>
        setMessages(language, texts as Record<MessageKey, string>);
    const key = (name: string) => name as MessageKey;

    it('gives the text in the current language', () => {
        load('id', { greeting: 'Halo' });
        expect(t(key('greeting'))).toBe('Halo');

        load('en', { greeting: 'Hello' });
        expect(t(key('greeting'))).toBe('Hello');
        expect(locale()).toBe('en');
    });

    it('fills in values, also when one name starts with another', () => {
        load('id', { gap: 'Jeda :min menit, perlu :minutes menit' });

        expect(t(key('gap'), { min: 10, minutes: 25 })).toBe(
            'Jeda 10 menit, perlu 25 menit',
        );
    });

    it('shows the key when a text is missing, so the gap is easy to spot', () => {
        load('id', {});

        expect(t(key('map.unknown'))).toBe('map.unknown');
    });

    it('chooses between singular and plural', () => {
        load('en', { rooms: ':count room|:count rooms' });

        expect(tn(key('rooms'), 1)).toBe('1 room');
        expect(tn(key('rooms'), 0)).toBe('0 rooms');
        expect(tn(key('rooms'), 1200)).toBe('1,200 rooms');
    });

    it('uses one form when a language has no plural', () => {
        load('id', { rooms: ':count ruang' });

        expect(tn(key('rooms'), 1)).toBe('1 ruang');
        expect(tn(key('rooms'), 1200)).toBe('1.200 ruang');
    });
});
