import type { RoomStatus, RoomType } from '@/rooms/types';
import type { Trip } from '@/travel/types';

/** A time that comes back every week. */
export type WeeklyTime = {
    /** From 1 for Monday to 7 for Sunday. */
    day: number;
    /** Such as "08:00". */
    from: string;
    until: string;
};

/** When a semester is, each such as "2026-08-18". */
export type TermDates = {
    /** The first day with classes. */
    starts_on: string;
    midterm_from: string;
    midterm_until: string;
    finals_from: string;
    finals_until: string;
};

/** A part of the day without classes. */
export type Break = {
    name: string;
    days: number[];
    from: string;
    until: string;
    active: boolean;
};

/** See App\Scheduling\Enums\ClassKind. */
export const CLASS_KINDS = ['lecture', 'practical', 'recitation'] as const;
export type ClassKind = (typeof CLASS_KINDS)[number];

/** Each year has a "TPL A" of its own. */
export type Group = [name: string, semester: number | null];

/** What people know a class by, see App\Scheduling\DescribeViolation. */
export type DescribedClass = {
    code: string;
    course: string;
    kind: ClassKind;
    groups: Group[];
    /** How many students, if someone has filled it in. */
    size: number | null;
    /** From 1 for Monday to 7 for Sunday. Null until someone plans the class. */
    day: number | null;
    /** In minutes since midnight. */
    start: number | null;
    minutes: number;
    online: boolean;
    /** The code of its room. */
    room: string | null;
    /** Where the room or the field is, such as "Dramaga FEM". */
    place: string | null;
};

/** A class in the list of a schedule. */
export type ClassRow = DescribedClass & {
    id: number;
    lecturers: { name: string; weeks: string | null }[];
    /** Such as "1–7", or null for every week. */
    weeks: string | null;
    /** How many the latest finished check found. Null if there was none yet. */
    problems: number | null;
};

/** Where a class is, see App\Scheduling\Enums\Delivery. */
export type Delivery = 'on_site' | 'online' | 'field';

/** What the form for a class starts with. */
export type ClassValues = {
    id: number;
    /** Of its course. */
    code: string;
    course: string;
    kind: ClassKind;
    units: number | null;
    /** Null for the usual length of its units. */
    minutes: number | null;
    groups: string[];
    size: number | null;
    /** Empty weeks mean all weeks of the class. */
    lecturers: { name: string; weeks: string }[];
    day: number | null;
    /** Such as "08:00". */
    start: string | null;
    weeks: string;
    delivery: Delivery;
    /** The code of its room. */
    room: string | null;
    zone_id: number | null;
    room_types: RoomType[];
    facilities: string[];
    version: string;
};

/** What a check needs to find every problem, see App\Scheduling\ClassList. */
export const NEEDED = ['time', 'room', 'size', 'groups', 'lecturers'] as const;
export type Needed = (typeof NEEDED)[number];

/** How many classes are without it. */
export type Unchecked = Record<Needed, number>;

/** What can be wrong, see App\Validation\Rule. */
export type Rule =
    | 'TRAVEL_TOO_SHORT'
    | 'REGION_SAME_DAY'
    | 'LONG_WALK'
    | 'TRAVEL_UNKNOWN'
    | 'LECTURER_OVERLAP'
    | 'GROUP_OVERLAP'
    | 'ROOM_OVERLAP'
    | 'LECTURER_UNAVAILABLE'
    | 'ROOM_BLOCKED'
    | 'OUTSIDE_HOURS'
    | 'BREAK_TIME'
    | 'ROOM_TOO_SMALL'
    | 'ROOM_WRONG_TYPE'
    | 'ROOM_LACKS_FACILITY';

/** A class as it was during the check. */
export type ProblemClass = DescribedClass & {
    /** Null if someone has deleted the class since. */
    id: number | null;
};

/**
 * Something that is wrong with a class, or with two together. Everything in it
 * is as it was during the check, see App\Scheduling\AuditData.
 */
export type Problem = {
    id: number;
    rule: Rule;
    /** "tight" is for trips that fit, but without the extra time. */
    level: 'broken' | 'tight' | 'unknown';
    /** Such as "1–7", or null for every week. */
    weeks: string | null;
    /** In minutes, for people who go from one class to the next. */
    gap: number | null;
    buffer: number | null;
    shortfall: number | null;
    /** The zones that they go between. */
    way: [from: number, to: number] | null;
    first: ProblemClass;
    second: ProblemClass | null;
    /** Who has the problem. */
    groups: Group[];
    /** Null for someone who is deleted by now. */
    lecturers: (string | null)[];
    /**
     * What is in the way, such as a break, in minutes since midnight. For
     * people on their way, the free time that they have.
     */
    period: [from: number, until: number] | null;
    peak: boolean;
    trip: Trip | null;
    seats?: number;
    room_type?: RoomType;
    /** Types of rooms, or facilities. */
    needs?: string[];
    closed?: Exclude<RoomStatus, 'active'> | null;
    break?: string | null;
    longest_walk?: number;
};

/** A campus or a zone. */
export type MovePlace = {
    /** Such as "Dramaga FEM". */
    name: string;
    /** For the map, where the name of the campus is close by. */
    short: string;
    at: [latitude: number, longitude: number];
};

/**
 * Moves between two places that don't work, both ways together. For two rooms
 * in one zone, both places are the same. See App\Scheduling\MoveData.
 */
export type MoveLine = {
    /** Such as "c1-c4". */
    key: string;
    between: [MovePlace, MovePlace];
    levels: Record<Problem['level'], number>;
    /** The most minutes that someone misses. Null where no gap is enough. */
    shortfall: number | null;
    /** Whether the places are too far apart for one day. */
    far: boolean;
};

/** How far the latest check is. Null if there was none yet. */
export type AuditState = {
    status: 'waiting' | 'running' | 'done' | 'failed';
    /** In percent. */
    progress: number;
    /** Whether it takes longer than usual. */
    late: boolean;
} | null;

/** What the latest finished check found. */
export type AuditResult = {
    at: string;
    classes: number;
    problems: number;
    levels: Record<Problem['level'], number>;
    unchecked: Unchecked;
    /** Whether some problems aren't kept, because there are too many. */
    capped: boolean;
    /** Whether something has changed since. */
    outdated: boolean;
};

export type Schedule = {
    id: number;
    name: string;
    /** Invented for development, not a schedule of IPB. */
    synthetic: boolean;
    /** The name of its semester. */
    term: string;
    /** How many. */
    classes: number;
    added_at: string;
    /** Null for a command, or when that account is gone. */
    added_by: string | null;
};
