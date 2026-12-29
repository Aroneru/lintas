import { Form, Head, Link } from '@inertiajs/react';
import { CircleCheck, Search, Trash2 } from 'lucide-react';
import ScheduleController from '@/actions/App/Http/Controllers/Schedules/ScheduleController';
import { Field } from '@/components/field';
import { Notice } from '@/components/notice';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { AuditBar } from '@/components/schedules/audit-bar';
import { KindFilter } from '@/components/schedules/kind-filter';
import { ProblemList } from '@/components/schedules/problem-list';
import { UncheckedList } from '@/components/schedules/unchecked-list';
import { SearchForm } from '@/components/search-form';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { moment, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { index, show } from '@/routes/schedules';
import { levelsInWords, resultInWords } from '@/schedules/audits';
import type {
    AuditResult,
    AuditState,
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
    /** With this search, in the order in which they are shown. */
    kinds: { rule: Rule; count: number }[];
    problems: Paginated<Problem> | null;
    /** Empty texts for filters that aren't used. */
    filters: { search: string; kind: Rule | '' };
};

/** How many problems of one kind are kept, see App\Scheduling\RunAudit. */
const MOST_OF_A_KIND = 1000;

export default function ShowSchedule({
    schedule,
    audit,
    result,
    kinds,
    problems,
    filters,
}: Props) {
    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6">
            <Head title={schedule.name} />
            <PageHeader title={schedule.name} description={about(schedule)}>
                <DeleteSchedule schedule={schedule} />
            </PageHeader>

            {schedule.synthetic && (
                <Notice>{t('schedules.synthetic_note')}</Notice>
            )}

            <AuditBar schedule={schedule.id} audit={audit} result={result} />

            {result && (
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
                        <UncheckedList unchecked={result.unchecked} />
                        {result.capped && (
                            <Notice>
                                {t('problems.capped', {
                                    most: number(MOST_OF_A_KIND),
                                })}
                            </Notice>
                        )}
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
        </div>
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
                <ProblemList problems={problems.data} />
                <Pagination page={problems} />
            </div>
        </div>
    );
}

/** Such as "Semester Gasal 2026/2027, 306 kelas, ditambahkan 29 Des 2026". */
function about({ term, classes, added_at, added_by }: Schedule): string {
    return t(added_by === null ? 'schedules.about' : 'schedules.about_by', {
        term,
        classes: tn('schedules.count_classes', classes),
        date: moment(added_at),
        name: added_by ?? '',
    });
}

function DeleteSchedule({ schedule }: { schedule: Schedule }) {
    return (
        <Dialog>
            <DialogTrigger>
                <Button variant="ghost">
                    <Trash2 aria-hidden />
                    {t('common.delete')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {t('schedules.delete_title', { name: schedule.name })}
                </DialogTitle>
                <DialogDescription>
                    {t('schedules.delete_note')}
                </DialogDescription>
                <Form {...ScheduleController.destroy.form(schedule.id)}>
                    {({ processing }) => (
                        <DialogFooter>
                            <DialogClose>
                                <Button type="button" variant="secondary">
                                    {t('common.cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                            >
                                {t('schedules.delete')}
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

ShowSchedule.layout = ({ schedule }: { schedule: Schedule }) => ({
    breadcrumbs: [
        { title: t('schedules.title'), href: index() },
        { title: schedule.name, href: show(schedule.id) },
    ],
});
