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
import { number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { create, edit, index } from '@/routes/groups';
import type { Paginated } from '@/types';

type Group = {
    id: number;
    name: string;
    /** How far its students are. */
    semester: number | null;
    /** The name of the group that it is a part of. */
    parent: string | null;
};

type Props = {
    groups: Paginated<Group>;
    /** The latest first. */
    terms: TermChoice[];
    filters: { search: string; term: number | null };
};

export default function Groups({
    groups,
    terms,
    filters: { search, term },
}: Props) {
    const query = term === null ? {} : { query: { term } };

    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6">
            <Head title={t('groups.title')} />
            <PageHeader
                title={t('groups.title')}
                description={t('groups.intro')}
            >
                {term !== null && (
                    <Button asChild>
                        <Link href={create(query)}>
                            <Plus aria-hidden />
                            {t('groups.add')}
                        </Link>
                    </Button>
                )}
            </PageHeader>

            {term === null ? (
                <p className="text-muted-foreground">{t('groups.no_terms')}</p>
            ) : (
                <>
                    <SearchForm
                        action={index.url()}
                        className="flex flex-wrap items-end gap-3"
                    >
                        <Field
                            label={t('groups.search')}
                            className="w-full sm:w-64"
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
                        <TermFilter terms={terms} chosen={term} />
                        <Button type="submit" variant="secondary">
                            <Search aria-hidden />
                            {t('common.search')}
                        </Button>
                    </SearchForm>

                    <div className="space-y-3">
                        <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            <p role="status" className="text-muted-foreground">
                                {groups.total > 0
                                    ? tn('groups.count', groups.total)
                                    : t(
                                          search !== ''
                                              ? 'groups.none_found'
                                              : 'groups.none_yet',
                                      )}
                            </p>
                            {search !== '' && (
                                <Link
                                    href={index(query)}
                                    className="underline underline-offset-4"
                                >
                                    {t('groups.clear')}
                                </Link>
                            )}
                        </div>
                        {groups.data.length > 0 && (
                            <DataTable
                                caption={t('groups.title')}
                                rows={groups.data}
                                rowKey={({ id }) => id}
                                columns={[
                                    {
                                        header: t('groups.name'),
                                        cell: ({ id, name }) => (
                                            <Link
                                                href={edit(id)}
                                                className="inline-block font-medium break-words underline-offset-4 hover:underline pointer-coarse:py-1"
                                            >
                                                {name}
                                            </Link>
                                        ),
                                    },
                                    {
                                        header: t('groups.semester'),
                                        cell: ({ semester }) =>
                                            semester !== null &&
                                            number(semester),
                                    },
                                    {
                                        header: t('groups.parent'),
                                        cell: ({ parent }) => parent,
                                    },
                                ]}
                            />
                        )}
                        <Pagination page={groups} />
                    </div>
                </>
            )}
        </div>
    );
}

Groups.layout = () => ({
    breadcrumbs: [{ title: t('groups.title'), href: index() }],
});
