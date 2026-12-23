import { asIs, field } from '@/lib/changes';
import { number, period } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { RoomStatus, RoomType, StepFree } from '@/rooms/types';

const list = (values: string[]) => values;

/** The values of a room, for lists of changes. */
export const roomFields = {
    code: field('rooms.code', asIs),
    building: field('rooms.building', asIs),
    building_id: field('log.building_number', number),
    floor: field('rooms.floor', number),
    capacity: field('rooms.capacity', number),
    type: field('rooms.type', (type: RoomType) => t(`rooms.type_${type}`)),
    step_free: field('rooms.step_free', (value: StepFree) =>
        t(`rooms.step_free_${value}`),
    ),
    status: field('rooms.status', (status: RoomStatus) =>
        t(`rooms.status_${status}`),
    ),
    facilities: field('rooms.facilities', list),
    aliases: field('rooms.aliases', list),
    managed_by: field('rooms.managed_by', asIs),
    note: field('rooms.note', asIs),
    blocks: field('rooms.blocks', (blocks: string[]) =>
        blocks.map((block) => {
            const [from, until] = block.split('/');

            return period(from, until);
        }),
    ),
};
