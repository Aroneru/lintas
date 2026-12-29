import { Link, router } from '@inertiajs/react';
import { ChevronDown, CircleCheck, Map } from 'lucide-react';
import { useEffect, useEffectEvent, useState } from 'react';
import { MapArea } from '@/components/map/map-area';
import { Notice } from '@/components/notice';
import { Pagination } from '@/components/pagination';
import { ProblemList } from '@/components/schedules/problem-list';
import { ResultLimits } from '@/components/schedules/result-limits';
import { SchedulePage } from '@/components/schedules/schedule-page';
import { Button } from '@/components/ui/button';
import { t, tn } from '@/lib/i18n';
import type { MovesMap } from '@/map/moves-map';
import { movesPreview } from '@/map/moves-preview';
import type { Tiles } from '@/map/types';
import { index, moves as movesRoute, show } from '@/routes/schedules';
import {
    countOf,
    LEVELS,
    lookOf,
    placesInWords,
    troubleInWords,
    worstLevel,
} from '@/schedules/moves';
import type {
    AuditResult,
    AuditState,
    MoveLine,
    Problem,
    Schedule,
} from '@/schedules/types';
import type { Paginated } from '@/types';
import '../../../css/moves.css';

type Props = {
    schedule: Schedule;
    audit: AuditState;
    /** Null until a check has finished. */
    result: AuditResult | null;
    /** The worst one first. */
    moves: MoveLine[];
    /** How many moves have no line, because a building is in no zone. */
    undrawn: number;
    /** The key of the line that someone chose, with its problems. */
    chosen: string | null;
    problems: Paginated<Problem> | null;
    tiles: Tiles;
};

/** What is new here when a check is done, or when someone chooses a line. */
const CHANGES = ['moves', 'undrawn', 'chosen', 'problems'];

/** Nothing else on the page changes, so people stay where they are. */
const inPlace = { only: CHANGES, preserveScroll: true, preserveState: true };

const loadMap = () =>
    import('@/map/moves-map').then(({ MovesMap }) => MovesMap);

export default function ScheduleMoves({
    schedule,
    audit,
    result,
    moves,
    undrawn,
    chosen,
    problems,
    tiles,
}: Props) {
    const count = moves.reduce((sum, line) => sum + countOf(line), undrawn);

    return (
        <SchedulePage
            schedule={schedule}
            audit={audit}
            result={result}
            title={t('moves.title')}
            refresh={CHANGES}
        >
            {result && (
                <section aria-labelledby="moves" className="space-y-5">
                    <div className="space-y-3">
                        <h2
                            id="moves"
                            className="flex items-center gap-2 text-lg font-semibold"
                        >
                            {count === 0 && (
                                <CircleCheck
                                    className="size-5 shrink-0 text-primary"
                                    aria-hidden
                                />
                            )}
                            {count === 0
                                ? t('moves.none')
                                : tn('moves.count', count)}
                        </h2>
                        <ResultLimits schedule={schedule.id} result={result} />
                        {undrawn > 0 && (
                            <Notice>
                                {tn('moves.undrawn', undrawn)}{' '}
                                <Link
                                    href={show(schedule.id, {
                                        query: { kind: 'TRAVEL_UNKNOWN' },
                                    })}
                                    className="font-medium underline underline-offset-4"
                                >
                                    {tn('moves.show_undrawn', undrawn)}
                                </Link>
                            </Notice>
                        )}
                    </div>
                    {moves.length > 0 && (
                        <Moves
                            schedule={schedule.id}
                            moves={moves}
                            chosen={chosen}
                            problems={problems}
                            tiles={tiles}
                        />
                    )}
                </section>
            )}
        </SchedulePage>
    );
}

/** The same lines on a map and in a list. Choosing one chooses it in both. */
function Moves({
    schedule,
    moves,
    chosen,
    problems,
    tiles,
}: Pick<Props, 'moves' | 'chosen' | 'problems' | 'tiles'> & {
    schedule: number;
}) {
    const [map, setMap] = useState<MovesMap | null>(null);
    const hrefOf = (key: string) =>
        movesRoute(schedule, { query: { between: key } });

    const chooseOnMap = useEffectEvent((key: string) =>
        router.visit(hrefOf(key), {
            ...inPlace,
            onSuccess: () => scrollToRow(key),
        }),
    );

    useEffect(() => {
        map?.show(moves, (key) => chooseOnMap(key));
        map?.choose(chosen);
    }, [map, moves, chosen]);

    return (
        <div className="grid gap-x-8 gap-y-5 lg:grid-cols-2">
            <div className="space-y-3 lg:sticky lg:top-4 lg:self-start">
                <MapArea
                    load={loadMap}
                    tiles={tiles}
                    map={map}
                    onReady={setMap}
                    preview={map ? undefined : movesPreview(moves)}
                    texts={{
                        label: t('moves.map'),
                        hint: t('moves.keyboard_hint'),
                        whole: t('moves.whole'),
                        failed: t('moves.map_failed'),
                        tilesFailed: t('moves.tiles_failed'),
                    }}
                    className="h-80 lg:h-[min(34rem,calc(100dvh-8rem))]"
                />
                <Legend moves={moves} />
                <p className="text-sm text-muted-foreground">
                    {t('moves.about')}
                </p>
            </div>
            <ul className="divide-y self-start border-y">
                {moves.map((line) => {
                    const isOpen = line.key === chosen;

                    return (
                        <li
                            key={line.key}
                            id={line.key}
                            className="scroll-mt-4"
                        >
                            <Link
                                {...inPlace}
                                href={
                                    isOpen
                                        ? movesRoute(schedule)
                                        : hrefOf(line.key)
                                }
                                aria-expanded={isOpen}
                                className="flex items-center gap-3 px-2.5 py-2.5 -outline-offset-2 hover:bg-accent hover:text-accent-foreground"
                            >
                                <span
                                    className={`move-count move-${worstLevel(line)}`}
                                >
                                    {countOf(line)}
                                </span>{' '}
                                <span className="min-w-0 flex-1">
                                    <span className="font-medium">
                                        {placesInWords(line)}
                                    </span>{' '}
                                    <span className="block text-sm text-muted-foreground">
                                        {troubleInWords(line)}
                                    </span>
                                </span>
                                <ChevronDown
                                    className={`size-4 shrink-0 text-muted-foreground ${isOpen ? 'rotate-180' : ''}`}
                                    aria-hidden
                                />
                            </Link>
                            {isOpen && problems && (
                                <div className="space-y-4 px-2.5 pt-2 pb-6">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="lg:hidden"
                                        disabled={!map}
                                        onClick={() => map?.scrollIntoView()}
                                    >
                                        <Map aria-hidden />
                                        {t('moves.on_map')}
                                    </Button>
                                    <ProblemList
                                        schedule={schedule}
                                        problems={problems.data}
                                    />
                                    <Pagination
                                        page={problems}
                                        visit={{
                                            ...inPlace,
                                            onSuccess: () =>
                                                scrollToRow(line.key),
                                        }}
                                    />
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

/** Only for the lines that are there. */
function Legend({ moves }: { moves: MoveLine[] }) {
    const levels = LEVELS.filter((level) =>
        moves.some((line) => worstLevel(line) === level),
    );

    return (
        <ul
            aria-label={t('moves.legend')}
            className="flex flex-wrap gap-x-5 gap-y-1 text-sm"
        >
            {levels.map((level) => {
                const { dashes, cap } = lookOf(level, 4);

                return (
                    <li key={level} className="flex items-center gap-2">
                        <svg
                            viewBox="0 0 36 8"
                            className={`h-2 w-9 move-${level}`}
                            aria-hidden
                        >
                            <path
                                d="M2 4H34"
                                className="move-line"
                                strokeWidth={4}
                                strokeDasharray={dashes}
                                strokeLinecap={cap}
                            />
                        </svg>
                        {t(`moves.level_${level}`)}
                    </li>
                );
            })}
        </ul>
    );
}

function scrollToRow(key: string): void {
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;

    document
        .getElementById(key)
        ?.scrollIntoView({ behavior: still ? 'auto' : 'smooth' });
}

ScheduleMoves.layout = ({ schedule }: { schedule: Schedule }) => ({
    breadcrumbs: [
        { title: t('schedules.title'), href: index() },
        { title: schedule.name, href: show(schedule.id) },
        { title: t('moves.title'), href: movesRoute(schedule.id) },
    ],
});
