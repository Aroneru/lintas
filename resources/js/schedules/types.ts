/** A time that comes back every week. */
export type WeeklyTime = {
    /** From 1 for Monday to 7 for Sunday. */
    day: number;
    /** Such as "08:00". */
    from: string;
    until: string;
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
export type ClassKind = 'lecture' | 'practical' | 'recitation';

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

/**
 * How many classes don't say enough to find every problem, such as those
 * without a room.
 */
export type Unchecked = Record<
    'time' | 'room' | 'size' | 'groups' | 'lecturers',
    number
>;
