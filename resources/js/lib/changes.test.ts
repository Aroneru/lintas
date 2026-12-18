import messages from '@lang/id.json';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import { listChange, valueChange } from '@/lib/changes';
import { setMessages } from '@/lib/i18n';
import { roomChange } from '@/rooms/changes';

beforeEach(() => setMessages('id', messages));

describe('what changed', () => {
    it('says the old and the new value', () => {
        expect(valueChange('40', '50')).toBe('dari 40 menjadi 50');
        expect(valueChange(null, 'Bagian Sarana')).toBe('diisi Bagian Sarana');
        expect(valueChange('Bagian Sarana', null)).toBe(
            'dikosongkan, semula Bagian Sarana',
        );
    });

    it('only names what is different in a list', () => {
        expect(listChange(['AC', 'papan tulis'], ['AC', 'proyektor'])).toBe(
            'ditambah proyektor; dihapus papan tulis',
        );
        expect(listChange([], ['AC', 'proyektor'])).toBe(
            'ditambah AC, proyektor',
        );
        expect(listChange(['AC'], [])).toBe('dihapus AC');
    });

    it('uses the words of the room pages', () => {
        expect(
            roomChange({
                field: 'type',
                old: 'classroom',
                new: 'computer_lab',
            }),
        ).toEqual({
            label: 'Jenis ruang',
            text: 'dari Ruang kelas menjadi Lab komputer',
        });
        expect(
            roomChange({ field: 'step_free', old: 'unknown', new: 'yes' }).text,
        ).toBe('dari Belum diketahui menjadi Ya');
        expect(
            roomChange({ field: 'capacity', old: 900, new: 1200 }).text,
        ).toBe('dari 900 menjadi 1.200');
        expect(roomChange({ field: 'aliases', old: ['A1'], new: [] })).toEqual({
            label: 'Kode lain',
            text: 'dihapus A1',
        });
    });
});
