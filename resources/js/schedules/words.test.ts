import { beforeEach, describe, expect, it } from 'vite-plus/test';
import en from '@lang/en.json';
import id from '@lang/id.json';
import { setMessages } from '@/lib/i18n';
import { groupsInWords, timeInWords } from '@/schedules/words';

beforeEach(() => setMessages('id', id));

describe('groupsInWords', () => {
    it('says the semester once for a joint class', () => {
        expect(groupsInWords([['TPL A', 3]])).toBe('TPL A, semester 3');
        expect(
            groupsInWords([
                ['TPL A', 3],
                ['TPL B', 3],
                ['TPL C', 3],
            ]),
        ).toBe('TPL A, TPL B dan TPL C, semester 3');
    });

    it('says which group is of which semester', () => {
        expect(
            groupsInWords([
                ['TPL A', 1],
                ['TPL B', 1],
                ['TPL A', 3],
            ]),
        ).toBe('TPL A dan TPL B, semester 1; TPL A, semester 3');
    });

    it('works without a semester, and without groups', () => {
        expect(groupsInWords([['Tamu', null]])).toBe('Tamu');
        expect(groupsInWords([])).toBe('');
    });
});

describe('timeInWords', () => {
    it('says when a class is', () => {
        expect(timeInWords({ day: 1, start: 480, minutes: 100 })).toBe(
            'Senin, 08.00–09.40',
        );

        setMessages('en', en);
        expect(timeInWords({ day: 6, start: 780, minutes: 170 })).toBe(
            'Saturday, 13:00–15:50',
        );
    });

    it('says nothing for a class without a time', () => {
        expect(timeInWords({ day: null, start: null, minutes: 100 })).toBe(
            null,
        );
    });
});
