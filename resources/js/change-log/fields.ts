import { asIs, field } from '@/lib/changes';
import type { Field } from '@/lib/changes';
import { clock, day, moment, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import type { Role } from '@/types';
import { roomFields } from '@/rooms/fields';
import type { RoomType } from '@/rooms/types';
import { daysInWords, hours } from '@/travel/peak-hours';
import type { PeakHours } from '@/travel/types';
import type {
    Break,
    ClassKind,
    DescribedClass,
    Group,
    WeeklyTime,
} from '@/schedules/types';
import { groupsInWords, placeInWords, timeInWords } from '@/schedules/words';

/** Everything that the change log keeps, see App\ChangeLog\Recorded. */
export type Kind =
    | 'campus'
    | 'zone'
    | 'building'
    | 'room'
    | 'term'
    | 'course'
    | 'student_group'
    | 'lecturer'
    | 'schedule'
    | 'class'
    | 'schedule_rules'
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
    term: {
        name: field('terms.name', asIs),
        starts_on: field('terms.starts_on', day),
        midterm_from: field('terms.midterm_from', day),
        midterm_until: field('terms.midterm_until', day),
        finals_from: field('terms.finals_from', day),
        finals_until: field('terms.finals_until', day),
        holidays: field('terms.holidays', (holidays: string[]) => holidays),
    },
    course: {
        code: field('courses.code', asIs),
        name: field('courses.name', asIs),
    },
    student_group: {
        name: field('groups.name', asIs),
        semester: field('groups.semester', number),
        parent: field('groups.parent', asIs),
    },
    lecturer: {
        times: field(
            'lecturers.times',
            (times: (WeeklyTime & { term: string })[]) =>
                times.map(
                    (time) =>
                        `${t(`day.${time.day}` as MessageKey)} ${hours(time)} (${time.term})`,
                ),
        ),
    },
    schedule: {
        name: field('schedules.name', asIs),
        term: field('schedules.term', asIs),
        classes: field('schedules.classes', number),
    },
    class: {
        course: field('schedules.course', asIs),
        kind: field('classes.kind', (kind: ClassKind) =>
            t(`schedules.kind_${kind}`),
        ),
        units: field('classes.units', number),
        groups: field('schedules.groups', (groups: Group[]) =>
            groups.map((group) => groupsInWords([group])),
        ),
        size: field('classes.size', number),
        lecturers: field(
            'schedules.lecturer',
            // Without a name for someone who is deleted by now.
            (lecturers: [name: string | null, weeks: string | null][]) =>
                lecturers.map(([name, weeks]) =>
                    [
                        name ?? t('lecturers.deleted'),
                        weeks !== null &&
                            `(${t('schedules.only_weeks', { weeks })})`,
                    ]
                        .filter(Boolean)
                        .join(' '),
                ),
        ),
        time: field(
            'schedules.time',
            (time: Pick<DescribedClass, 'day' | 'start' | 'minutes'>) =>
                timeInWords(time) ??
                `${t('schedules.no_time')}, ${inMinutes(time.minutes)}`,
        ),
        weeks: field('classes.weeks', asIs),
        place: field('schedules.place', placeInWords),
        room_types: field('classes.room_types', (types: RoomType[]) =>
            types.map((type) => t(`rooms.type_${type}`)),
        ),
        facilities: field(
            'classes.needed_facilities',
            (names: string[]) => names,
        ),
    },
    schedule_rules: {
        days: field('rules.days', (days: number[]) =>
            days.map((day) => t(`day.${day}` as MessageKey)),
        ),
        opens: field('rules.opens', clock),
        closes: field('rules.closes', clock),
        lecture_minutes: field('rules.lecture_minutes', inMinutes),
        practical_minutes: field('rules.practical_minutes', inMinutes),
        recitation_minutes: field('rules.recitation_minutes', inMinutes),
        breaks: field('rules.breaks', (breaks: Break[]) =>
            breaks.map(
                (one) =>
                    `${one.name} ${hours(one)} (${one.active ? daysInWords(one.days) : t('rules.break_off')})`,
            ),
        ),
        longest_walk: field('rules.longest_walk', inMinutes),
    },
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
