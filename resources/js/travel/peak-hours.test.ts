import { afterEach, describe, expect, it } from 'vite-plus/test';
import en from '@lang/en.json';
import id from '@lang/id.json';
import { setMessages } from '@/lib/i18n';
import { peakHours } from '@/travel/peak-hours';

afterEach(() => setMessages('id', id));

describe('peakHours', () => {
    const rushes = [
        { from: '06:30', until: '08:30' },
        { from: '15:30', until: '18:30' },
    ];

    it('says when traffic is slow in the language of the page', () => {
        const settings = { peak_days: [1, 2, 3, 4, 5], peak_periods: rushes };

        setMessages('id', id);
        expect(peakHours(settings)).toBe(
            'Senin sampai Jumat, 06.30–08.30 dan 15.30–18.30',
        );
        setMessages('en', en);
        expect(peakHours(settings)).toBe(
            'Monday to Friday, 06:30–08:30 and 15:30–18:30',
        );
    });

    it.each([
        [[6], 'Sabtu'],
        [[5, 6], 'Jumat dan Sabtu'],
        [[1, 3, 5], 'Senin, Rabu dan Jumat'],
        [[1, 2, 3, 6], 'Senin, Selasa, Rabu dan Sabtu'],
        [[1, 2, 3, 4, 5, 6, 7], 'Senin sampai Minggu'],
    ])('names the days %j', (days, expected) => {
        setMessages('id', id);
        expect(
            peakHours({ peak_days: days, peak_periods: rushes.slice(0, 1) }),
        ).toBe(`${expected}, 06.30–08.30`);
    });

    it('is empty when there are none', () => {
        expect(peakHours({ peak_days: [], peak_periods: rushes })).toBeNull();
        expect(peakHours({ peak_days: [1], peak_periods: [] })).toBeNull();
    });
});
