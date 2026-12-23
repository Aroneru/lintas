import { asIs, field } from '@/lib/changes';
import type { Field } from '@/lib/changes';
import { number } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Role } from '@/types';
import { roomFields } from '@/rooms/fields';

/** Everything that the change log keeps, see App\ChangeLog\Recorded. */
export type Kind = 'campus' | 'zone' | 'building' | 'room' | 'user';

// Always in square metres: "from 1.2 ha to 1.2 ha" would say nothing.
const area_m2 = field('map.area', (area: number) =>
    t('map.m2', { area: number(area, 0) }),
);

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
    user: {
        roles: field('users.roles', (roles: Role[]) =>
            roles.map((role) => t(`roles.${role}`)),
        ),
    },
};
