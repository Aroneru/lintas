import messages from '@lang/id.json';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import { fields } from '@/change-log/fields';
import { changesInWords, valuesInWords } from '@/lib/changes';
import { setMessages } from '@/lib/i18n';

beforeEach(() => setMessages('id', messages));

/** The words for one change of a room. */
const room = (field: string, old: unknown, after: unknown) =>
    changesInWords(fields.room, [{ field, old, new: after }])[0].text;

describe('changesInWords', () => {
    it('says the old and the new value', () => {
        expect(room('capacity', 900, 1200)).toBe('dari 900 menjadi 1.200');
        expect(room('managed_by', null, 'Bagian Sarana')).toBe(
            'diisi Bagian Sarana',
        );
        expect(room('managed_by', 'Bagian Sarana', null)).toBe(
            'dikosongkan, semula Bagian Sarana',
        );
    });

    it('uses the words of the room pages', () => {
        expect(room('type', 'classroom', 'computer_lab')).toBe(
            'dari Ruang kelas menjadi Lab komputer',
        );
        expect(room('step_free', 'unknown', 'yes')).toBe(
            'dari Belum diketahui menjadi Ya',
        );
    });

    it('only names what is different in a list', () => {
        expect(
            room('facilities', ['AC', 'papan tulis'], ['AC', 'proyektor']),
        ).toBe('ditambah proyektor; dihapus papan tulis');
        expect(room('aliases', [], ['A1', 'A2'])).toBe('ditambah A1, A2');
        expect(room('aliases', null, ['A1'])).toBe('ditambah A1');
    });

    it('writes times the way people in Bogor read them', () => {
        expect(
            room(
                'blocks',
                [],
                ['2026-12-21T00:00:00+00:00/2026-12-21T17:30:00+07:00'],
            ).replace(/\s/g, ' '),
        ).toMatch(/^ditambah 21 Des 2026.* 07[.:]00\s?[–-]\s?17[.:]30$/);
    });

    it('has a fixed order, and never hides a field it does not know', () => {
        const lines = changesInWords(fields.room, [
            { field: 'colour', old: 'red', new: 'blue' },
            { field: 'status', old: 'active', new: 'unused' },
            { field: 'code', old: 'CB 3', new: 'CB 4' },
        ]);

        expect(lines).toEqual([
            { label: 'Kode ruang', text: 'dari CB 3 menjadi CB 4' },
            { label: 'Status', text: 'dari Dipakai menjadi Tidak dipakai' },
            { label: 'colour', text: 'dari red menjadi blue' },
        ]);
    });

    it('shows small changes of a large area', () => {
        expect(
            changesInWords(fields.zone, [
                { field: 'area_m2', old: 12_340, new: 12_380 },
            ]),
        ).toEqual([
            { label: 'Luas di peta', text: 'dari 12.340 m² menjadi 12.380 m²' },
        ]);
    });
});

describe('valuesInWords', () => {
    it('lists what something new or deleted had, without empty fields', () => {
        expect(
            valuesInWords(fields.room, [
                { field: 'aliases', old: null, new: [] },
                { field: 'facilities', old: null, new: ['AC', 'proyektor'] },
                { field: 'code', old: null, new: 'CB 3' },
            ]),
        ).toEqual([
            { label: 'Kode ruang', text: 'CB 3' },
            { label: 'Fasilitas', text: 'AC, proyektor' },
        ]);
        expect(
            valuesInWords(fields.user, [
                { field: 'roles', old: ['student', 'scheduler'], new: null },
            ]),
        ).toEqual([{ label: 'Peran', text: 'Mahasiswa, Penjadwal' }]);
    });
});
