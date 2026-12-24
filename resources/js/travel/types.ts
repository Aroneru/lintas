/** How people get from one class to the next, see App\Travel\Enums\Mode. */
export const MODES = ['walk', 'ojol', 'car', 'angkot', 'bus'] as const;
export type Mode = (typeof MODES)[number];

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

/** How routes become minutes, see App\Travel\Models\TravelSettings. */
export type Settings = PeakHours & {
    walk_kmh: number;
    pickup_minutes: number;
    /** To another room. */
    same_zone_minutes: number;
    buffer_within: number;
    buffer_between: number;
    /** Extra for a ride in peak hours. */
    peak_minutes_per_km: number;
    version: string;
};

export type Problems = {
    /** Zones, from and to. */
    missing: [number, number][];
    /** Zones. */
    outdated: number[];
};

export type RouteStep = {
    by: 'walk' | 'ride';
    /** A pick-up point, or null for the place where the trip ends. */
    to: string | null;
    metres: number;
    /** On the map, see map/polyline.ts. */
    line: string;
};

/** A way that was calculated once, see App\Travel\Models\TravelRoute. */
export type Route = { network: 'walk' | 'ride'; steps: RouteStep[] };

/** A time that someone set by hand, from door to door. */
export type Override = {
    id: number;
    mode: Mode;
    minutes: number;
    /** Null to add the estimate for peak hours. */
    peak_minutes: number | null;
    reason: string;
    updated_at: string;
    /** Who changed it last, or null when that account is gone. */
    by: string | null;
};

/** A trip that someone timed. */
export type Run = {
    id: number;
    mode: Mode;
    minutes: number;
    started_at: string;
    in_peak: boolean;
    note: string | null;
    by: string | null;
};
