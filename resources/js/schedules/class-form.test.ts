import { beforeEach, describe, expect, it } from 'vite-plus/test';
import en from '@lang/en.json';
import id from '@lang/id.json';
import { setMessages } from '@/lib/i18n';
import {
    courseWith,
    endOf,
    minutesOf,
    roomCode,
    roomFacts,
    usualMinutes,
} from '@/schedules/class-form';
import type { RoomChoice } from '@/schedules/class-form';

beforeEach(() => setMessages('id', id));

const perUnit = { lecture: 50, practical: 100, recitation: 50 };

const lab: RoomChoice = {
    code: 'SIN-CLB-A1.01',
    type: 'computer_lab',
    capacity: 40,
    place: 'Cilibende',
};

describe('how long a class takes', () => {
    it('follows from its units and its kind', () => {
        expect(usualMinutes('lecture', '3', perUnit)).toBe(150);
        expect(usualMinutes('practical', '2', perUnit)).toBe(200);
    });

    it('is what someone fills in instead', () => {
        expect(minutesOf('170', 200)).toBe(170);
        expect(minutesOf('', 200)).toBe(200);
        expect(minutesOf('90', null)).toBe(90);
    });

    it("isn't known while something is missing or impossible", () => {
        expect(usualMinutes('lecture', '', perUnit)).toBe(null);
        expect(usualMinutes('lecture', '0', perUnit)).toBe(null);
        expect(usualMinutes('lecture', '1.5', perUnit)).toBe(null);
        expect(minutesOf('', null)).toBe(null);
        expect(minutesOf('-5', 100)).toBe(null);
    });
});

describe('endOf', () => {
    it('is in minutes since midnight', () => {
        expect(endOf('08:00', 100)).toBe(9 * 60 + 40);
        expect(endOf('22:20', 100)).toBe(24 * 60);
    });

    it("isn't there without a start, without a length, or the next day", () => {
        expect(endOf('', 100)).toBe(null);
        expect(endOf('08:00', null)).toBe(null);
        expect(endOf('22:21', 100)).toBe(null);
    });
});

describe('courseWith', () => {
    const courses = [
        { code: 'TPL1201', name: 'Basis Data' },
        { code: 'TPL1202', name: 'Statistika' },
    ];

    it('finds a course however someone types its code', () => {
        expect(courseWith(' tpl1202 ', courses)?.name).toBe('Statistika');
    });

    it("doesn't guess", () => {
        expect(courseWith('TPL12', courses)).toBe(undefined);
        expect(courseWith('', courses)).toBe(undefined);
    });
});

describe('a room in the list', () => {
    it('comes with what someone needs to choose it', () => {
        expect(roomFacts(lab)).toBe(
            'SIN-CLB-A1.01 (Cilibende, lab komputer, 40 orang)',
        );

        setMessages('en', en);
        expect(roomFacts(lab)).toBe(
            'SIN-CLB-A1.01 (Cilibende, computer lab, 40 people)',
        );
    });

    it('is sent with its code only', () => {
        expect(roomCode(roomFacts(lab), [lab])).toBe('SIN-CLB-A1.01');
        // The server knows more rooms, and says what is wrong.
        expect(roomCode('sin-clb-a1.01', [lab])).toBe('sin-clb-a1.01');
        expect(roomCode('', [lab])).toBe('');
    });
});
