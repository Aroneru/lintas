import { Link } from '@inertiajs/react';
import { CircleCheck, Search } from 'lucide-react';
import { Field } from '@/components/field';
import { Pagination } from '@/components/pagination';
import { ChosenClass } from '@/components/schedules/chosen-class';
import { KindFilter } from '@/components/schedules/kind-filter';
import { ProblemList } from '@/components/schedules/problem-list';
import { ResultLimits } from '@/components/schedules/result-limits';
import { SchedulePage } from '@/components/schedules/schedule-page';
import { SearchForm } from '@/components/search-form';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t, tn } from '@/lib/i18n';
import { index, show } from '@/routes/schedules';
import { levelsInWords, resultInWords } from '@/schedules/audits';
import type {
    AuditResult,
    AuditState,
    ClassRow,
    Problem,
    Rule,
    Schedule,
} from '@/schedules/types';
import type { Paginated } from '@/types';

type Props = {
    schedule: Schedule;
    audit: AuditState;
    /** Null until a check has finished. */
    result: AuditResult | null;
    /** Whose problems these are, or null for all classes. */
    class: ClassRow | null;
    /** With this search, in the order in which they are shown. */
    kinds: { rule: Rule; count: number }[];
    problems: Paginated<Problem> | null;
    /** Empty texts for filters that aren't used. */
    filters: { search: string; kind: Rule | '' };
};

/** What is new here when a check is done. */
const CHANGES = ['class', 'kinds', 'problems'];

export default function ShowSchedule({
    schedule,
    audit,
    result,
    class: chosen,
    kinds,
    problems,
    filters,
}: Props) {
    return (
        <SchedulePage
            schedule={schedule}
            audit={audit}
            result={result}
            title={t('problems.title')}
            refresh={CHANGES}
        >
            {chosen && (
                <section aria-labelledby="class" className="space-y-5">
                    <ChosenClass schedule={schedule.id} chosen={chosen} />
                    {problems && (
                        <>
                            <ProblemList
                                schedule={schedule.id}
                                problems={problems.data}
                            />
                            <Pagination page={problems} />
                        </>
                    )}
                </section>
            )}
            {!chosen && result && (
                <section aria-labelledby="result" className="space-y-5">
                    <div className="space-y-3">
                        <div>
                            <h2
                                id="result"
                                className="flex items-center gap-2 text-lg font-semibold"
                            >
                                {result.problems === 0 && (
                                    <CircleCheck
                                        className="size-5 shrink-0 text-primary"
                                        aria-hidden
                                    />
                                )}
                                {resultInWords(result)}
                            </h2>
                            <p className="text-muted-foreground">
                                {levelsInWords(result)}
                            </p>
                        </div>
                        <ResultLimits schedule={schedule.id} result={result} />
                    </div>
                    {result.problems > 0 && problems && (
                        <Problems
                            schedule={schedule}
                            kinds={kinds}
                            problems={problems}
                            filters={filters}
                        />
                    )}
                </section>
            )}
        </SchedulePage>
    );
}

/** The problems, with a search and one link for each kind. */
function Problems({
    schedule,
    kinds,
    problems,
    filters: { search, kind },
}: Pick<Props, 'schedule' | 'kinds' | 'filters'> & {
    problems: Paginated<Problem>;
}) {
    const isFiltered = search !== '' || kind !== '';

    return (
        <div className="grid gap-x-10 gap-y-5 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <div className="space-y-4">
                <SearchForm action={show.url(schedule.id)}>
                    {kind !== '' && (
                        <input type="hidden" name="kind" value={kind} />
                    )}
                    <Field label={t('problems.search')}>
                        {(control) => (
                            <div className="flex gap-2">
                                <Input
                                    {...control}
                                    type="search"
                                    name="search"
                                    defaultValue={search}
                                    autoComplete="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    enterKeyHint="search"
                                />
                                <Button
                                    type="submit"
                                    variant="secondary"
                                    size="icon"
                                    aria-label={t('common.search')}
                                >
                                    <Search aria-hidden />
                                </Button>
                            </div>
                        )}
                    </Field>
                </SearchForm>
                <KindFilter
                    kinds={kinds}
                    chosen={kind}
                    hrefOf={(kind) =>
                        show(schedule.id, {
                            query: {
                                search: search || undefined,
                                kind: kind || undefined,
                            },
                        })
                    }
                />
            </div>

            <div className="min-w-0 space-y-4">
                <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <p role="status" className="text-muted-foreground">
                        {problems.total > 0
                            ? tn('problems.count', problems.total)
                            : t('problems.none_found')}
                    </p>
                    {isFiltered && (
                        <Link
                            href={show(schedule.id)}
                            className="underline underline-offset-4"
                        >
                            {t('problems.clear')}
                        </Link>
                    )}
                </div>
                <ProblemList schedule={schedule.id} problems={problems.data} />
                <Pagination page={problems} />
            </div>
        </div>
    );
}

ShowSchedule.layout = ({ schedule }: { schedule: Schedule }) => ({
    breadcrumbs: [
        { title: t('schedules.title'), href: index() },
        { title: schedule.name, href: show(schedule.id) },
    ],
});
