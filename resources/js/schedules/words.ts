import { clock, list } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import type { DescribedClass, Group } from '@/schedules/types';

/** Such as "TPL A dan TPL B, semester 3". */
export function groupsInWords(groups: Group[]): string {
    const semesters = [...new Set(groups.map(([, semester]) => semester))];

    return semesters
        .map((semester) => {
            const names = groups.filter((group) => group[1] === semester);
            const name = list(names.map(([name]) => name));

            return semester === null
                ? name
                : t('groups.with_semester', { name, semester });
        })
        .join('; ');
}

/** Such as "Senin, 08.00–09.40", or null for a class that isn't planned yet. */
export function timeInWords({
    day,
    start,
    minutes,
}: Pick<DescribedClass, 'day' | 'start' | 'minutes'>): string | null {
    return day === null || start === null
        ? null
        : `${t(`day.${day}` as MessageKey)}, ${clock(start)}–${clock(start + minutes)}`;
}

/** Such as "SIN-CLB-A1.01, Cilibende", or "Lapangan, Dramaga Faperta". */
export function placeInWords({
    online,
    room,
    place,
}: Pick<DescribedClass, 'online' | 'room' | 'place'>): string {
    if (online) {
        return t('schedules.online');
    }

    return place === null
        ? t('schedules.no_room')
        : `${room ?? t('schedules.field')}, ${place}`;
}
