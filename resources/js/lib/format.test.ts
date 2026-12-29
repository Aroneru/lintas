import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import en from '@lang/en.json';
import id from '@lang/id.json';
import {
    area,
    clock,
    day,
    days,
    distance,
    moment,
    number,
    period,
} from '@/lib/format';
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

    it('writes the time of a class, from a text or from minutes', () => {
        setMessages('id', id);
        expect(clock('07:00')).toBe('07.00');
        expect(clock(7 * 60)).toBe('07.00');
        expect(clock(15 * 60 + 50)).toBe('15.50');
        expect(clock(5)).toBe('00.05');

        setMessages('en', en);
        expect(clock(15 * 60 + 50)).toBe('15:50');
    });

    it('writes a date without a time, wherever the reader is', () => {
        setMessages('id', id);
        expect(day('2026-08-18')).toBe('18 Agu 2026');
        expect(day('2026-12-31')).toBe('31 Des 2026');

        setMessages('en', en);
        expect(day('2026-08-18')).toBe('Aug 18, 2026');
        expect(days('2026-10-05', '2026-10-17')).toBe(
            'Oct 5, 2026 – Oct 17, 2026',
        );
        expect(days('2026-10-05', '2026-10-05')).toBe('Oct 5, 2026');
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
        expect(moment('2026-12-21T07:00:00+07:00')).toBe('21 Des 2026, 07.00');
        expect(moment('2026-12-31T16:59:59Z')).toBe('31 Des 2026, 23.59');
        expect(moment('2026-12-31T17:00:00Z')).toBe('1 Jan 2027, 00.00');

        setMessages('en', en);
        expect(moment('2026-12-21T00:00:00Z')).toBe('Dec 21, 2026, 7:00 AM');
        expect(moment('2026-05-21T05:05:00Z')).toBe('May 21, 2026, 12:05 PM');
        expect(moment('2026-05-20T17:05:00Z')).toBe('May 21, 2026, 12:05 AM');
    });

    it('writes from when until when', () => {
        const morning = '2031-01-06T00:00:00Z';

        setMessages('id', id);
        expect(period(morning, '2031-01-06T10:30:00Z')).toBe(
            '6 Jan 2031, 07.00–17.30',
        );
        expect(period(morning, '2031-08-07T10:30:00Z')).toBe(
            '6 Jan 2031, 07.00 – 7 Agu 2031, 17.30',
        );

        setMessages('en', en);
        expect(period(morning, '2031-01-06T10:30:00Z')).toBe(
            'Jan 6, 2031, 7:00 AM – 5:30 PM',
        );
        expect(period(morning, '2031-08-07T10:30:00Z')).toBe(
            'Jan 6, 2031, 7:00 AM – Aug 7, 2031, 5:30 PM',
        );
    });

    it('writes the months like the browser would', () => {
        for (const [language, texts] of [
            ['id', id],
            ['en', en],
        ] as const) {
            setMessages(language, texts);
            const browser = new Intl.DateTimeFormat(language, {
                month: 'short',
                timeZone: 'Asia/Jakarta',
            });

            for (let month = 1; month <= 12; month++) {
                const at = `2026-${String(month).padStart(2, '0')}-15T00:00:00Z`;
                expect(moment(at)).toContain(browser.format(new Date(at)));
            }
        }
    });

    it("doesn't use the browser's date formats, which other browsers and the server write differently", async () => {
        vi.resetModules();
        const i18n = await import('@/lib/i18n');
        const format = await import('@/lib/format');
        const made = vi.spyOn(Intl, 'DateTimeFormat');

        i18n.setMessages('id', id);
        format.moment('2026-12-21T00:00:00Z');
        format.period('2026-12-21T00:00:00Z', '2026-12-21T10:30:00Z');

        expect(made).not.toHaveBeenCalled();
    });
});
