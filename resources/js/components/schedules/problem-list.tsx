import { Link } from '@inertiajs/react';
import { CircleHelp, CircleX, Pencil, TriangleAlert } from 'lucide-react';
import { ClassPlace } from '@/components/schedules/class-parts';
import { StepList } from '@/components/travel/trip-steps';
import { clock } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import { edit as editClass } from '@/routes/schedules/classes';
import { show as showTravel } from '@/routes/travel';
import {
    hasRoute,
    neededMinutes,
    reason,
    subject,
    verdict,
} from '@/schedules/problems';
import type { Problem, ProblemClass } from '@/schedules/types';
import { groupsInWords } from '@/schedules/words';
import '../../../css/problems.css';

const ICONS = {
    broken: CircleX,
    tight: TriangleAlert,
    unknown: CircleHelp,
} as const;

/** Problems in the given order, with a heading above each kind. */
export function ProblemList({
    schedule,
    problems,
}: {
    /** The id of the schedule that they are in. */
    schedule: number;
    problems: Problem[];
}) {
    const kinds = [...new Set(problems.map(({ rule }) => rule))];

    return (
        <div className="@container space-y-8">
            {kinds.map((kind) => (
                <section key={kind} aria-labelledby={kind}>
                    <h3 id={kind} className="border-b pb-2 font-semibold">
                        {t(`problems.${kind}`)}
                    </h3>
                    <ul className="divide-y">
                        {problems
                            .filter(({ rule }) => rule === kind)
                            .map((problem) => (
                                <Item
                                    key={problem.id}
                                    schedule={schedule}
                                    problem={problem}
                                />
                            ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}

function Item({ schedule, problem }: { schedule: number; problem: Problem }) {
    const { first, second, weeks, level } = problem;
    const Icon = ICONS[level];
    const short = verdict(problem);
    const about = subject(problem);
    const when = [
        first.day === null
            ? t('schedules.no_time')
            : t(`day.${first.day}` as MessageKey),
        weeks !== null && t('schedules.only_weeks', { weeks }),
    ];

    return (
        <li className="space-y-1.5 py-4">
            <div className="flex flex-wrap items-baseline gap-x-3">
                <h4 className="font-medium break-words">
                    {about === first.room ? (
                        <span className="plate">{about}</span>
                    ) : (
                        about
                    )}
                </h4>
                <p className="text-sm text-muted-foreground">
                    {when.filter(Boolean).join(', ')}
                </p>
            </div>
            <ol className="journey text-sm">
                <Stop schedule={schedule} session={first} about={about} />
                <li className="journey-why space-y-1" data-level={level}>
                    <Icon aria-hidden />
                    <p>
                        {short && (
                            <strong className="font-semibold">{short}.</strong>
                        )}{' '}
                        {reason(problem)}
                    </p>
                    <Way problem={problem} />
                </li>
                {second && (
                    <Stop schedule={schedule} session={second} about={about} />
                )}
            </ol>
        </li>
    );
}

/** One of the classes, on the line of the journey. */
function Stop({
    schedule,
    session,
    about,
}: {
    schedule: number;
    session: ProblemClass;
    /** What the line above the problem says already. */
    about: string;
}) {
    const { id, start, minutes, code, course, kind, size } = session;
    const groups = groupsInWords(session.groups);
    const name = `${t(`schedules.kind_${kind}`)} ${code}`;

    return (
        <li className="journey-stop grid grid-cols-[6.5rem_minmax(0,1fr)] gap-x-4 gap-y-0.5 pr-10 @xl:grid-cols-[6.5rem_10rem_minmax(0,1fr)]">
            <span className="font-medium tabular-nums">
                {start === null
                    ? tn('travel.count_minutes', minutes)
                    : `${clock(start)}–${clock(start + minutes)}`}
            </span>
            <ClassPlace
                {...session}
                className="flex flex-wrap items-baseline gap-x-2 @xl:block"
            />
            <span className="col-span-2 min-w-0 break-words @xl:col-span-1">
                {course}
                <span className="block text-muted-foreground">
                    {[
                        name,
                        groups !== about && groups,
                        size !== null && tn('schedules.count_students', size),
                    ]
                        .filter(Boolean)
                        .join(', ')}
                </span>
            </span>
            {/* Someone may have deleted it since. */}
            {id !== null && (
                <Link
                    href={editClass([schedule, id])}
                    aria-label={t('classes.edit', { name })}
                    title={t('classes.edit_this')}
                    className="absolute top-0 right-0 grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-accent-foreground pointer-coarse:-right-1.5 pointer-coarse:size-11"
                >
                    <Pencil aria-hidden className="size-4" />
                </Link>
            )}
        </li>
    );
}

/** More about the trip, for people who want to know. */
function Way({ problem }: { problem: Problem }) {
    const { rule, way, trip, buffer, second } = problem;

    if (rule === 'TRAVEL_TOO_SHORT' && trip) {
        return (
            <details>
                <summary className="w-fit cursor-pointer underline underline-offset-4 pointer-coarse:py-2">
                    {t('problems.why', { minutes: neededMinutes(problem) })}
                </summary>
                <div className="max-w-sm space-y-2 pt-1 pb-2">
                    <StepList
                        parts={trip.parts}
                        buffer={buffer ?? 0}
                        destination={second?.place ?? ''}
                    />
                    {way && hasRoute(problem) && (
                        <>
                            <p className="text-muted-foreground">
                                {t(`travel.mode_${trip.mode}`)},{' '}
                                {t(`travel.origin_${trip.origin}`)}.
                            </p>
                            <WayLink way={way} text={t('problems.show_way')} />
                        </>
                    )}
                </div>
            </details>
        );
    }

    return way && (rule === 'LONG_WALK' || rule === 'TRAVEL_UNKNOWN') ? (
        <WayLink
            way={way}
            text={t(
                rule === 'LONG_WALK'
                    ? 'problems.show_way'
                    : 'problems.enter_way',
            )}
        />
    ) : null;
}

function WayLink({ way, text }: { way: [number, number]; text: string }) {
    return (
        <Link
            href={showTravel(way)}
            className="inline-block underline underline-offset-4 pointer-coarse:py-2"
        >
            {text}
        </Link>
    );
}
