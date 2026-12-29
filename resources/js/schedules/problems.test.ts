import { beforeEach, describe, expect, it } from 'vite-plus/test';
import en from '@lang/en.json';
import id from '@lang/id.json';
import { setMessages } from '@/lib/i18n';
import {
    hasRoute,
    peopleInWords,
    reason,
    subject,
    verdict,
} from '@/schedules/problems';
import type { Problem, ProblemClass } from '@/schedules/types';

beforeEach(() => setMessages('id', id));

const session = (values: Partial<ProblemClass> = {}): ProblemClass => ({
    id: 1,
    code: 'MK101',
    course: 'Basis Data',
    kind: 'lecture',
    groups: [['TPL A', 3]],
    size: 38,
    day: 1,
    start: 900,
    minutes: 50,
    online: false,
    room: 'CLB 1.01',
    place: 'Cilibende',
    ...values,
});

const trip: Problem['trip'] = {
    mode: 'ojol',
    origin: 'computed',
    minutes: 16,
    other_way: false,
    parts: [],
};

/** Ten minutes from one class to the next, for a trip of 16 and 5 extra. */
const problem = (values: Partial<Problem> = {}): Problem => ({
    id: 1,
    rule: 'TRAVEL_TOO_SHORT',
    level: 'broken',
    weeks: null,
    gap: 10,
    buffer: 5,
    shortfall: 11,
    way: [1, 2],
    first: session(),
    second: session({ start: 960, place: 'Baranangsiang' }),
    groups: [['TPL A', 3]],
    lecturers: [],
    period: [950, 960],
    peak: false,
    trip,
    ...values,
});

/** One class that is a problem by itself. */
const alone = (values: Partial<Problem>): Problem =>
    problem({
        second: null,
        gap: null,
        buffer: null,
        shortfall: null,
        way: null,
        groups: [],
        period: null,
        trip: null,
        ...values,
    });

it('names everyone who has the problem', () => {
    const people = (groups: Problem['groups'], lecturers: (string | null)[]) =>
        peopleInWords({ groups, lecturers });

    expect(people([['TPL A', 3]], [])).toBe('TPL A, semester 3');
    expect(
        people(
            [
                ['TPL A', 3],
                ['TPL B', 3],
            ],
            ['Ani Contoh', null],
        ),
    ).toBe('TPL A dan TPL B, semester 3; Ani Contoh; Dosen yang sudah dihapus');
    expect(people([], [])).toBe('');
});

describe('what a problem is about', () => {
    it.each<[string, Problem, string]>([
        [
            'the people who have it',
            problem({ groups: [], lecturers: ['Ani Contoh'] }),
            'Ani Contoh',
        ],
        [
            'the room, for two classes in one room',
            problem({ rule: 'ROOM_OVERLAP', groups: [] }),
            'CLB 1.01',
        ],
        [
            'whoever has the class, when one class is the problem',
            alone({ rule: 'ROOM_TOO_SMALL' }),
            'TPL A, semester 3',
        ],
        [
            'the class itself, when nobody is known',
            alone({ rule: 'BREAK_TIME', first: session({ groups: [] }) }),
            'MK101 Basis Data',
        ],
    ])('is %s', (_, problem, words) => {
        expect(subject(problem)).toBe(words);
    });
});

it('gives the minutes that are missing, and says whether the trip itself fits', () => {
    expect(verdict(problem())).toBe('Tidak mungkin, kurang 11 menit');
    expect(verdict(problem({ level: 'tight', gap: 18, shortfall: 3 }))).toBe(
        'Terlalu mepet, kurang 3 menit',
    );
    expect(verdict(problem({ rule: 'LONG_WALK' }))).toBeNull();
    expect(verdict(alone({ rule: 'ROOM_TOO_SMALL' }))).toBeNull();
});

it('has a route to look at, unless both rooms are in one zone', () => {
    expect(hasRoute(problem({ way: [1, 2] }))).toBe(true);
    expect(hasRoute(problem({ way: [2, 2] }))).toBe(false);
    expect(hasRoute(alone({ rule: 'ROOM_TOO_SMALL' }))).toBe(false);
});

describe('the reason', () => {
    it.each<[string, Problem, string]>([
        ['a short gap', problem(), 'Jeda 10 menit, perlu 21 menit.'],
        [
            'an online class in between',
            problem({ second: session({ start: 1080 }), period: [950, 960] }),
            'Jeda 10 menit, perlu 21 menit. Karena ada kelas daring di antaranya, waktu untuk pindah hanya 15.50–16.00.',
        ],
        [
            'another city',
            problem({ rule: 'REGION_SAME_DAY', trip: null }),
            'Kedua tempat ini terlalu jauh untuk hari yang sama, berapa pun jedanya.',
        ],
        [
            'a long walk',
            problem({ rule: 'LONG_WALK', longest_walk: 15 }),
            'Jalan kakinya 16 menit. Paling lama boleh 15 menit.',
        ],
        [
            'an unknown trip',
            problem({ rule: 'TRAVEL_UNKNOWN', level: 'unknown', trip: null }),
            'Belum ada waktu tempuh antara kedua tempat ini, jadi belum bisa dipastikan apakah jedanya cukup.',
        ],
        [
            'a building in no zone',
            problem({
                rule: 'TRAVEL_UNKNOWN',
                level: 'unknown',
                trip: null,
                way: null,
            }),
            'Salah satu gedung ini belum ada di zona mana pun, jadi waktu tempuhnya belum bisa dihitung.',
        ],
        [
            'two classes of a lecturer',
            problem({ rule: 'LECTURER_OVERLAP', period: [540, 590] }),
            'Keduanya berjalan bersamaan pada 09.00–09.50.',
        ],
        [
            'two classes of a group',
            problem({ rule: 'GROUP_OVERLAP', period: [540, 590] }),
            'Keduanya berjalan bersamaan pada 09.00–09.50.',
        ],
        [
            'two classes in a room',
            problem({ rule: 'ROOM_OVERLAP', period: [540, 590] }),
            'Keduanya berjalan bersamaan pada 09.00–09.50.',
        ],
        [
            'a lecturer who is away',
            alone({ rule: 'LECTURER_UNAVAILABLE', period: [780, 900] }),
            'Tidak bisa mengajar pada 13.00–15.00.',
        ],
        [
            'a room that is closed for a while',
            alone({ rule: 'ROOM_BLOCKED', period: [480, 720] }),
            'Ruang ini ditutup pada 08.00–12.00.',
        ],
        [
            'a room that is closed all day',
            alone({ rule: 'ROOM_BLOCKED', period: [0, 1440] }),
            'Ruang ini ditutup sepanjang hari.',
        ],
        [
            'a room that is being renovated',
            alone({ rule: 'ROOM_BLOCKED', closed: 'renovation' }),
            'Ruang ini sedang direnovasi.',
        ],
        [
            'too late',
            alone({ rule: 'OUTSIDE_HOURS', period: [420, 1080] }),
            'Jam kuliah 07.00–18.00.',
        ],
        [
            'a day without classes',
            alone({ rule: 'OUTSIDE_HOURS', first: session({ day: 7 }) }),
            'Tidak ada kuliah pada hari Minggu.',
        ],
        [
            'a break',
            alone({
                rule: 'BREAK_TIME',
                break: 'Salat Jumat',
                period: [690, 780],
            }),
            'Bersamaan dengan Salat Jumat, 11.30–13.00.',
        ],
        [
            'too few seats',
            alone({ rule: 'ROOM_TOO_SMALL', seats: 30 }),
            'Ruang ini untuk 30 orang, kelasnya 38 mahasiswa.',
        ],
        [
            'the wrong room',
            alone({
                rule: 'ROOM_WRONG_TYPE',
                room_type: 'classroom',
                needs: ['computer_lab', 'laboratory'],
            }),
            'Perlu lab komputer atau laboratorium. Ruang ini ruang kelas.',
        ],
        [
            'a room without what the class needs',
            alone({ rule: 'ROOM_LACKS_FACILITY', needs: ['Mikroskop', 'AC'] }),
            'Tidak ada di ruang ini: Mikroskop dan AC.',
        ],
    ])('for %s', (_, given, expected) => {
        expect(reason(given)).toBe(expected);
    });

    it('is there in English too', () => {
        setMessages('en', en);

        expect(verdict(problem())).toBe('Impossible, 11 minutes short');
        expect(reason(problem())).toBe(
            'The gap is 10 minutes, 21 minutes are needed.',
        );
        expect(
            reason(
                alone({
                    rule: 'ROOM_WRONG_TYPE',
                    room_type: 'classroom',
                    needs: ['computer_lab', 'laboratory'],
                }),
            ),
        ).toBe('Needed: computer lab or laboratory. This room: classroom.');
    });
});
