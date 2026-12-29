import { clock, list } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import type { RoomType } from '@/rooms/types';
import type { Problem } from '@/schedules/types';
import { groupsInWords } from '@/schedules/words';

const minutes = (count: number): string => tn('travel.count_minutes', count);

/** Who has the problem, such as "TPL A, semester 3; Ani Contoh". */
export function peopleInWords({
    groups,
    lecturers,
}: Pick<Problem, 'groups' | 'lecturers'>): string {
    return [
        groupsInWords(groups),
        ...lecturers.map((name) => name ?? t('lecturers.deleted')),
    ]
        .filter(Boolean)
        .join('; ');
}

/** Who or what a problem is about, for the line above it. */
export function subject(problem: Problem): string {
    const { rule, first } = problem;

    return (
        (rule === 'ROOM_OVERLAP' && first.room) ||
        peopleInWords(problem) ||
        // One class is the problem, so it's about whoever has that class.
        groupsInWords(first.groups) ||
        `${first.code} ${first.course}`
    );
}

/** How bad a trip that doesn't fit is. Null for every other problem. */
export function verdict({ rule, level, shortfall }: Problem): string | null {
    return rule === 'TRAVEL_TOO_SHORT'
        ? t('problems.verdict', {
              level: t(
                  level === 'tight'
                      ? 'problems.level_tight'
                      : 'problems.level_broken',
              ),
              minutes: minutes(shortfall ?? 0),
          })
        : null;
}

/** Why something is a problem, in one or two sentences. */
export function reason(problem: Problem): string {
    const { first, second, period } = problem;
    const from = period === null ? '' : clock(period[0]);
    const until = period === null ? '' : clock(period[1]);
    const needs = problem.needs ?? [];

    switch (problem.rule) {
        case 'TRAVEL_TOO_SHORT': {
            const numbers = t('problems.gap_and_need', {
                gap: minutes(problem.gap ?? 0),
                need: minutes(neededMinutes(problem)),
            });
            // Nobody can travel during an online class, so it takes a part of
            // the time between the other two.
            const isWhole =
                period?.[0] === (first.start ?? 0) + first.minutes &&
                period[1] === second?.start;

            return isWhole
                ? numbers
                : `${numbers} ${t('problems.free_time', { from, until })}`;
        }
        case 'REGION_SAME_DAY':
            return t('problems.other_city');
        case 'LONG_WALK':
            return t('problems.longest_walk', {
                minutes: problem.trip?.minutes ?? 0,
                most: problem.longest_walk ?? 0,
            });
        case 'TRAVEL_UNKNOWN':
            return t(
                problem.way === null
                    ? 'problems.no_zone'
                    : 'problems.no_travel_time',
            );
        case 'LECTURER_OVERLAP':
        case 'GROUP_OVERLAP':
        case 'ROOM_OVERLAP':
            return t('problems.together', { from, until });
        case 'LECTURER_UNAVAILABLE':
            return t('problems.away', { from, until });
        case 'ROOM_BLOCKED':
            if (problem.closed) {
                return t('problems.room_status', {
                    status: t(`rooms.status_${problem.closed}`).toLowerCase(),
                });
            }

            return period?.[0] === 0 && period[1] === 24 * 60
                ? t('problems.room_closed_all_day')
                : t('problems.room_closed', { from, until });
        case 'OUTSIDE_HOURS':
            return period === null
                ? t('problems.no_classes', {
                      day: t(`day.${first.day}` as MessageKey),
                  })
                : t('problems.hours', { from, until });
        case 'BREAK_TIME':
            return t('problems.break', {
                name: problem.break ?? t('rules.breaks'),
                from,
                until,
            });
        case 'ROOM_TOO_SMALL':
            return t('problems.seats', {
                seats: problem.seats ?? 0,
                size: first.size ?? 0,
            });
        case 'ROOM_WRONG_TYPE': {
            const name = (type: string) =>
                t(`rooms.type_${type as RoomType}`).toLowerCase();

            return t('problems.room_type', {
                needs: list(needs.map(name), t('common.or')),
                type: name(problem.room_type ?? 'other'),
            });
        }
        case 'ROOM_LACKS_FACILITY':
            return t('problems.facilities', { names: list(needs) });
    }
}

/** Between two rooms of one zone there is only a fixed time, no route. */
export const hasRoute = ({ way }: Problem): boolean =>
    way !== null && way[0] !== way[1];

/** The trip together with the extra time. */
export const neededMinutes = ({ trip, buffer }: Problem): number =>
    (trip?.minutes ?? 0) + (buffer ?? 0);
