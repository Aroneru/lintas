import { listChange, valueChange } from '@/lib/changes';
import { number } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { RoomStatus, RoomType, StepFree } from '@/rooms/types';

/** One value of a room that is different, with the names the server uses. */
export type RoomChange =
    | Change<'type', RoomType>
    | Change<'step_free', StepFree>
    | Change<'status', RoomStatus>
    | Change<'floor' | 'capacity', number>
    | Change<'facilities' | 'aliases', string[]>
    | Change<'code' | 'building' | 'managed_by' | 'note', string | null>;

type Change<Field extends string, Value> = {
    field: Field;
    old: Value;
    new: Value;
};

/** A change in words, such as "Kapasitas" and "dari 40 menjadi 50". */
export function roomChange(change: RoomChange): {
    label: string;
    text: string;
} {
    return { label: t(`rooms.${change.field}`), text: inWords(change) };
}

function inWords(change: RoomChange): string {
    switch (change.field) {
        case 'type':
            return valueChange(
                t(`rooms.type_${change.old}`),
                t(`rooms.type_${change.new}`),
            );
        case 'step_free':
            return valueChange(
                t(`rooms.step_free_${change.old}`),
                t(`rooms.step_free_${change.new}`),
            );
        case 'status':
            return valueChange(
                t(`rooms.status_${change.old}`),
                t(`rooms.status_${change.new}`),
            );
        case 'floor':
        case 'capacity':
            return valueChange(number(change.old), number(change.new));
        case 'facilities':
        case 'aliases':
            return listChange(change.old, change.new);
        default:
            return valueChange(change.old, change.new);
    }
}
