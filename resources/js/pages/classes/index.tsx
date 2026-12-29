import { Link } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { Field } from '@/components/field';
import { Pagination } from '@/components/pagination';
import {
    ClassGroups,
    ClassLecturers,
    ClassName,
    ClassPlace,
    ClassTime,
} from '@/components/schedules/class-parts';
import { SchedulePage } from '@/components/schedules/schedule-page';
import { SearchForm } from '@/components/search-form';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { t, tn } from '@/lib/i18n';
import { index as schedules, show } from '@/routes/schedules';
import { create, edit, index } from '@/routes/schedules/classes';
import { NEEDED } from '@/schedules/types';
import type {
    AuditResult,
    AuditState,
    ClassRow,
    Needed,
    Schedule,
} from '@/schedules/types';
import type { Paginated } from '@/types';

type Props = {
    schedule: Schedule;
    audit: AuditState;
    result: AuditResult | null;
    classes: Paginated<ClassRow>;
    /** Empty texts for filters that aren't used. */
    filters: { search: string; without: Needed | '' };
};

/** What is new here when a check is done. */
const CHANGES = ['classes'];

export default function Classes({
    schedule,
    audit,
    result,
    classes,
    filters: { search, without },
}: Props) {
    const isFiltered = search !== '' || without !== '';

    return (
        <SchedulePage
            schedule={schedule}
            audit={audit}
            result={result}
            title={t('classes.title')}
            refresh={CHANGES}
        >
            <div className="flex flex-wrap items-end justify-between gap-3">
                <SearchForm
                    action={index.url(schedule.id)}
                    className="flex flex-wrap items-end gap-3"
                >
                    <Field
                        label={t('classes.search')}
                        className="w-full sm:w-88"
                    >
                        {(control) => (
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
                        )}
                    </Field>
                    <Field label={t('classes.show')} className="min-w-40">
                        {(control) => (
                            <Select
                                {...control}
                                name="without"
                                defaultValue={without}
                            >
                                <option value="">{t('classes.all')}</option>
                                {NEEDED.map((needed) => (
                                    <option key={needed} value={needed}>
                                        {t(`classes.without_${needed}`)}
                                    </option>
                                ))}
                            </Select>
                        )}
                    </Field>
                    <Button type="submit" variant="secondary">
                        <Search aria-hidden />
                        {t('common.search')}
                    </Button>
                </SearchForm>
                <Button asChild>
                    <Link href={create(schedule.id)}>
                        <Plus aria-hidden />
                        {t('classes.add')}
                    </Link>
                </Button>
            </div>

            <div className="space-y-3">
                <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <p role="status" className="text-muted-foreground">
                        {classes.total > 0
                            ? tn('schedules.count_classes', classes.total)
                            : t(
                                  isFiltered
                                      ? 'classes.none_found'
                                      : 'classes.none_yet',
                              )}
                    </p>
                    {isFiltered && (
                        <Link
                            href={index(schedule.id)}
                            className="underline underline-offset-4"
                        >
                            {t('classes.clear')}
                        </Link>
                    )}
                </div>

                {classes.data.length > 0 && (
                    <DataTable
                        caption={t('classes.title')}
                        rows={classes.data}
                        rowKey={({ id }) => id}
                        columns={[
                            {
                                header: t('schedules.course'),
                                cell: (row) => (
                                    <Link
                                        href={edit([schedule.id, row.id])}
                                        className="block min-w-0 underline-offset-4 hover:underline pointer-coarse:py-1"
                                    >
                                        <ClassName {...row} />
                                    </Link>
                                ),
                            },
                            {
                                header: t('schedules.groups'),
                                cell: (row) => <ClassGroups {...row} />,
                            },
                            {
                                header: t('schedules.time'),
                                cell: (row) => <ClassTime {...row} />,
                            },
                            {
                                header: t('schedules.place'),
                                cell: (row) => <ClassPlace {...row} />,
                            },
                            {
                                header: t('schedules.lecturer'),
                                cell: (row) => <ClassLecturers {...row} />,
                            },
                            {
                                header: t('problems.title'),
                                cell: (row) => (
                                    <Problems schedule={schedule.id} {...row} />
                                ),
                            },
                        ]}
                    />
                )}
                <Pagination page={classes} />
            </div>
        </SchedulePage>
    );
}

/** How many a class has, as a link to them. */
function Problems({
    schedule,
    id,
    problems,
}: Pick<ClassRow, 'id' | 'problems'> & { schedule: number }) {
    if (problems === null || problems === 0) {
        return (
            <span className="text-muted-foreground">
                {t(problems === null ? 'audits.never' : 'classes.no_problems')}
            </span>
        );
    }

    return (
        <Link
            href={show(schedule, { query: { class: id } })}
            className="font-medium whitespace-nowrap underline underline-offset-4 pointer-coarse:py-1"
        >
            {tn('problems.count', problems)}
        </Link>
    );
}

Classes.layout = ({ schedule }: Props) => ({
    breadcrumbs: [
        { title: t('schedules.title'), href: schedules() },
        { title: schedule.name, href: show(schedule.id) },
        { title: t('classes.title'), href: index(schedule.id) },
    ],
});
