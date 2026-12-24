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
