import { asIs, field } from '@/lib/changes';
import type { Field } from '@/lib/changes';
import { moment, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import type { Role } from '@/types';
import { roomFields } from '@/rooms/fields';
import { hours } from '@/travel/peak-hours';
import type { PeakHours } from '@/travel/types';

/** Everything that the change log keeps, see App\ChangeLog\Recorded. */
export type Kind =
    | 'campus'
    | 'zone'
    | 'building'
    | 'room'
    | 'travel_run'
    | 'travel_override'
    | 'travel_settings'
    | 'user';

// Always in square metres: "from 1.2 ha to 1.2 ha" would say nothing.
const area_m2 = field('map.area', (area: number) =>
    t('map.m2', { area: number(area, 0) }),
);

const inMinutes = (minutes: number) =>
    tn('travel.count_minutes', minutes, { count: number(minutes) });

export const fields: Record<Kind, Record<string, Field>> = {
    campus: { area_m2 },
    zone: {
        code: field('zones.code', asIs),
        name: field('zones.name', asIs),
        area_m2,
    },
    building: {
        name: field('buildings.name', asIs),
        code: field('buildings.code', asIs),
        other_names: field('buildings.other_names', asIs),
        levels: field('buildings.levels', number),
        area_m2,
    },
    room: roomFields,
    travel_run: {
        started_at: field('travel.started_at', moment),
        minutes: field('travel.minutes', inMinutes),
    },
    travel_override: {
        minutes: field('travel.outside_peak', inMinutes),
        peak_minutes: field('travel.in_peak', inMinutes),
    },
    travel_settings: {
        walk_kmh: field('travel.walk_kmh', (speed: number) =>
            t('travel.kmh', { speed: number(speed) }),
        ),
        pickup_minutes: field('travel.pickup_minutes', inMinutes),
        same_zone_minutes: field('travel.step_within', inMinutes),
        buffer_within: field('travel.buffer_within', inMinutes),
        buffer_between: field('travel.buffer_between', inMinutes),
        peak_days: field('travel.peak_days', (days: number[]) =>
            days.map((day) => t(`day.${day}` as MessageKey)),
        ),
        peak_periods: field(
            'travel.peak',
            (periods: PeakHours['peak_periods']) => periods.map(hours),
        ),
        peak_minutes_per_km: field('travel.peak_minutes_per_km', inMinutes),
    },
    user: {
        roles: field('users.roles', (roles: Role[]) =>
            roles.map((role) => t(`roles.${role}`)),
        ),
    },
};
