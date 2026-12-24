import { asIs, field } from '@/lib/changes';
import type { Field } from '@/lib/changes';
import { moment, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import type { Role } from '@/types';
import { roomFields } from '@/rooms/fields';

/** Everything that the change log keeps, see App\ChangeLog\Recorded. */
export type Kind =
    | 'campus'
    | 'zone'
    | 'building'
    | 'room'
    | 'travel_run'
    | 'travel_override'
    | 'user';

// Always in square metres: "from 1.2 ha to 1.2 ha" would say nothing.
const area_m2 = field('map.area', (area: number) =>
    t('map.m2', { area: number(area, 0) }),
);

const inMinutes = (minutes: number) => tn('travel.count_minutes', minutes);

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
        minutes: field('travel.minutes_outside_peak', inMinutes),
        peak_minutes: field('travel.minutes_in_peak', inMinutes),
    },
    user: {
        roles: field('users.roles', (roles: Role[]) =>
            roles.map((role) => t(`roles.${role}`)),
        ),
    },
};
