import { t, tn } from '@/lib/i18n';
import type { RoomType } from '@/rooms/types';
import type { ClassKind } from '@/schedules/types';

/** A room that someone can choose for a class. */
export type RoomChoice = {
    code: string;
    type: RoomType;
    capacity: number;
    /** Such as "Dramaga FEM". */
    place: string;
};

/** A whole number above zero, or null for everything else. */
const whole = (text: string): number | null =>
    /^\s*\d+\s*$/.test(text) && Number(text) > 0 ? Number(text) : null;

/** How long a class with these units usually takes. */
export function usualMinutes(
    kind: ClassKind,
    units: string,
    /** The minutes for one unit. */
    perUnit: Record<ClassKind, number>,
): number | null {
    const count = whole(units);

    return count === null ? null : count * perUnit[kind];
}

/** The length that someone fills in, or else the usual one. */
export const minutesOf = (typed: string, usual: number | null): number | null =>
    typed.trim() === '' ? usual : whole(typed);

/** When a class ends, in minutes since midnight, if it's still the same day. */
export function endOf(start: string, minutes: number | null): number | null {
    if (start === '' || minutes === null) {
        return null;
    }

    const [hour, minute] = start.split(':').map(Number);
    const end = hour * 60 + minute + minutes;

    return end > 24 * 60 ? null : end;
}

export const courseWith = <Course extends { code: string }>(
    code: string,
    courses: Course[],
): Course | undefined =>
    courses.find(
        (course) => course.code.toUpperCase() === code.trim().toUpperCase(),
    );

/**
 * A room in the list of suggestions. Everything is in the text itself: some
 * browsers show an explanation next to a suggestion, others instead of it.
 */
export const roomFacts = ({ code, type, capacity, place }: RoomChoice) =>
    t('classes.room_facts', {
        code,
        place,
        type: t(`rooms.type_${type}`).toLowerCase(),
        people: tn('rooms.people', capacity),
    });

/** The code of the room that someone chose, or else what they typed. */
export const roomCode = (text: string, rooms: RoomChoice[]): string =>
    rooms.find((room) => roomFacts(room) === text)?.code ?? text;
