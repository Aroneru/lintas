import { Head, Link } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { Field } from '@/components/field';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchForm } from '@/components/search-form';
import { TermFilter } from '@/components/term-filter';
import type { TermChoice } from '@/components/term-filter';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t, tn } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import { create, edit, index } from '@/routes/lecturers';
import type { WeeklyTime } from '@/schedules/types';
import { hours } from '@/travel/peak-hours';
import type { Paginated } from '@/types';

type Lecturer = {
    id: number;
    name: string;
    code: string | null;
    /** When they can't teach in the chosen semester. */
    times: WeeklyTime[];
};

type Props = {
    lecturers: Paginated<Lecturer>;
    /** The latest first. */
    terms: TermChoice[];
    filters: { search: string; term: number | null };
};

export default function Lecturers({
    lecturers,
    terms,
    filters: { search, term },
}: Props) {
    const query = term === null ? {} : { query: { term } };

    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6">
            <Head title={t('lecturers.title')} />
            <PageHeader
                title={t('lecturers.title')}
                description={t('lecturers.intro')}
            >
                <Button asChild>
                    <Link href={create(query)}>
                        <Plus aria-hidden />
                        {t('lecturers.add')}
                    </Link>
                </Button>
            </PageHeader>

            <SearchForm
                action={index.url()}
                className="flex flex-wrap items-end gap-3"
            >
                <Field label={t('lecturers.search')} className="w-full sm:w-64">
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
                {term !== null && <TermFilter terms={terms} chosen={term} />}
                <Button type="submit" variant="secondary">
                    <Search aria-hidden />
                    {t('common.search')}
                </Button>
            </SearchForm>

            <div className="space-y-3">
                <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <p role="status" className="text-muted-foreground">
                        {lecturers.total > 0
                            ? tn('lecturers.count', lecturers.total)
                            : t(
                                  search !== ''
                                      ? 'lecturers.none_found'
                                      : 'lecturers.none_yet',
                              )}
                    </p>
                    {search !== '' && (
                        <Link
                            href={index(query)}
                            className="underline underline-offset-4"
                        >
                            {t('lecturers.clear')}
                        </Link>
                    )}
                </div>
                {lecturers.data.length > 0 && (
                    <DataTable
                        caption={t('lecturers.title')}
                        rows={lecturers.data}
                        rowKey={({ id }) => id}
                        columns={[
                            {
                                header: t('lecturers.name'),
                                cell: ({ id, name }) => (
                                    <Link
                                        href={edit(id, query)}
                                        className="inline-block font-medium break-words underline-offset-4 hover:underline pointer-coarse:py-1"
                                    >
                                        {name}
                                    </Link>
                                ),
                            },
                            {
                                header: t('lecturers.code'),
                                cell: ({ code }) => code,
                            },
                            {
                                header: t('lecturers.times'),
                                cell: ({ times }) =>
                                    times.length > 0 && (
                                        <span className="min-w-0">
                                            {times.map((time, index) => (
                                                <span
                                                    key={index}
                                                    className="block"
                                                >
                                                    {t(
                                                        `day.${time.day}` as MessageKey,
                                                    )}
                                                    , {hours(time)}
                                                </span>
                                            ))}
                                        </span>
                                    ),
                            },
                        ]}
                    />
                )}
                <Pagination page={lecturers} />
            </div>
        </div>
    );
}

Lecturers.layout = () => ({
    breadcrumbs: [{ title: t('lecturers.title'), href: index() }],
});
