import { beforeEach, expect, it } from 'vite-plus/test';
import id from '@lang/id.json';
import { setMessages } from '@/lib/i18n';
import { levelsInWords, resultInWords, stateInWords } from '@/schedules/audits';
import type { AuditResult } from '@/schedules/types';

beforeEach(() => setMessages('id', id));

const result = (values: Partial<AuditResult> = {}): AuditResult => ({
    at: '2026-12-29T19:30:00+07:00',
    classes: 306,
    problems: 48,
    levels: { broken: 44, tight: 4, unknown: 0 },
    unchecked: { time: 0, room: 0, size: 0, groups: 0, lecturers: 0 },
    capped: false,
    outdated: false,
    ...values,
});

it('says how far a check is', () => {
    const state = (status: 'waiting' | 'running' | 'failed' | 'done') =>
        stateInWords({ status, progress: 40, late: false });

    expect(stateInWords(null)).toBe('Belum diperiksa');
    expect(state('waiting')).toBe('Menunggu diperiksa');
    expect(state('running')).toBe('Sedang diperiksa');
    expect(state('failed')).toBe('Pemeriksaan terakhir gagal');
    // The result says more than "done" could.
    expect(state('done')).toBe('');
});

it('says how much is wrong, and also when nothing is', () => {
    expect(resultInWords(result())).toBe('48 masalah di 306 kelas');
    expect(resultInWords(result({ problems: 0, classes: 1 }))).toBe(
        'Tidak ada masalah di 1 kelas',
    );
});

it('leaves out levels that nothing has', () => {
    expect(levelsInWords(result())).toBe(
        '44 melanggar aturan, 4 terlalu mepet',
    );
    expect(
        levelsInWords(result({ levels: { broken: 0, tight: 0, unknown: 2 } })),
    ).toBe('2 belum pasti');
    expect(
        levelsInWords(result({ levels: { broken: 0, tight: 0, unknown: 0 } })),
    ).toBe('');
});
