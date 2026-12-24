import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import en from '@lang/en.json';
import id from '@lang/id.json';
import { area, distance, moment, number, period } from '@/lib/format';
import { setMessages } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';

afterEach(() => {
    vi.restoreAllMocks();
    setMessages('id', id);
});

describe('format', () => {
    it('writes numbers the way the language of the page does', () => {
        setMessages('id', id);
        expect(number(1234.56)).toBe('1.234,6');
        expect(number(1234.56, 0)).toBe('1.235');
        expect(area(4514)).toBe('4.514 m²');

        setMessages('en', en);
        expect(number(1234.56)).toBe('1,234.6');
        expect(number(1234.56, 0)).toBe('1,235');
    });

    it('writes distances the way people say them', () => {
        setMessages('id', id);
        expect(distance(543)).toBe('540 m');
        expect(distance(994)).toBe('990 m');
        expect(distance(995)).toBe('1 km');
        expect(distance(1139)).toBe('1,1 km');
        expect(distance(13_053)).toBe('13,1 km');
        // Two doors next to each other are never at the same place.
        expect(distance(3)).toBe('10 m');

        setMessages('en', en);
        expect(distance(1139)).toBe('1.1 km');
    });

    it('writes numbers exactly like the browser would', () => {
        const values = [
            0, 0.04, 0.05, 0.15, 0.25, 1, 1.005, 2.5, 9.95, 12, 999, 999.95,
            1000, 1234.5, 4514, 99_999.5, 1_000_000, 1_234_567.891, 45_140_000,
            -0.5, -1234.5, 0.0000001,
        ];

        for (const [language, texts] of [
            ['id', id],
            ['en', en],
        ] as const) {
            setMessages(language, texts);

            for (const decimals of [0, 1, 2]) {
                const browser = new Intl.NumberFormat(language, {
                    maximumFractionDigits: decimals,
                });

                for (const value of values) {
                    expect(
                        number(value, decimals),
                        `${language} ${value}`,
                    ).toBe(browser.format(value));
                }
            }
        }
    });

    it("doesn't make the browser's number formats, which a slow phone needs long for", async () => {
        vi.resetModules();
        const i18n = await import('@/lib/i18n');
        const format = await import('@/lib/format');
        const made = vi.spyOn(Intl, 'NumberFormat');
        const written = vi.spyOn(Number.prototype, 'toLocaleString');

        i18n.setMessages('id', {
            ...id,
            rooms: ':count ruang',
        } as Record<MessageKey, string>);
        format.number(1234.5);
        format.area(45_140);
        i18n.tn('rooms' as MessageKey, 1200);

        expect(made).not.toHaveBeenCalled();
        expect(written).not.toHaveBeenCalled();
    });

    it('always shows the time in Jakarta', () => {
        setMessages('id', id);
        expect(moment('2026-12-21T00:00:00Z')).toBe('21 Des 2026, 07.00');
        expect(period('2026-12-21T00:00:00Z', '2026-12-21T10:30:00Z')).toBe(
            '21 Des 2026 07.00–17.30',
        );

        setMessages('en', en);
        expect(moment('2026-12-21T00:00:00Z')).toBe('Dec 21, 2026, 7:00 AM');
    });
});
