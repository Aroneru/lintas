/** How people get from one class to the next, see App\Travel\Enums\Mode. */
export type Mode = 'walk' | 'ojol' | 'car' | 'angkot' | 'bus';

/** How we know a time, see App\Travel\Enums\Origin. */
export type Origin = 'computed' | 'measured' | 'manual';

export type Zone = {
    id: number;
    /** Null for a campus that isn't divided. */
    code: string | null;
    name: string;
};

export type Campus = { name: string; region: string; zones: Zone[] };

/** The minutes between two classes, or null if nobody knows them yet. */
export type Cell = [minutes: number, mode: Mode, origin: Origin] | null;

/** From every zone of a region (rows) to every zone (columns). */
export type Table = { region: string; normal: Cell[][]; peak: Cell[][] };

export type Step = {
    kind: 'walk' | 'pickup' | 'ride' | 'trip' | 'peak' | 'within';
    minutes: number;
    /** A pick-up point, or null for the place where the trip ends. */
    to: string | null;
};

export type Trip = {
    mode: Mode;
    origin: Origin;
    minutes: number;
    /** Someone entered this walk for the other direction. */
    other_way: boolean;
    parts: Step[];
};

export type Gap = { minutes: number; buffer: number; trip: Trip };

export type PeakHours = {
    /** From 1 for Monday to 7 for Sunday. */
    peak_days: number[];
    /** Such as 06:30 until 08:30. */
    peak_periods: { from: string; until: string }[];
};

export type Problems = {
    /** Zones, from and to. */
    missing: [number, number][];
    /** Zones. */
    outdated: number[];
};
