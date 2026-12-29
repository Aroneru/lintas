import { Head, Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { fields } from '@/change-log/fields';
import type { Kind } from '@/change-log/fields';
import { ChangeList } from '@/components/change-list';
import { DataTable } from '@/components/data-table';
import { Field } from '@/components/field';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchForm } from '@/components/search-form';
import { Button } from '@/components/ui/button';
import { Select } from '@/components/ui/select';
import { changesInWords, valuesInWords } from '@/lib/changes';
import type { Change } from '@/lib/changes';
import { moment } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import { changeLog } from '@/routes';
import type { Mode } from '@/travel/types';
import type { Paginated } from '@/types';

type Entry = {
    id: number;
    at: string;
    kind: Kind;
    /** Null for a building without a name, an account that is gone, and settings. */
    name: string | null;
    /** Only for times between two zones. */
    mode: Mode | null;
    /** Only for a class: the name of the schedule that it is in. */
    schedule: string | null;
    event: 'created' | 'updated' | 'deleted';
    source: 'import' | null;
    /** Null for a command on the server. The name goes with the account. */
    by: { name: string | null } | null;
    /** Whether the outline changed. The outline itself stays on the server. */
    redrawn: boolean;
    changes: Change[];
};

type Props = {
    entries: Paginated<Entry>;
    /** Empty texts for filters that aren't used. */
    filters: { kind: Kind | ''; person: number | '' };
    kinds: Kind[];
    people: { id: number; name: string }[];
};

export default function ChangeLog({ entries, filters, kinds, people }: Props) {
    const filtered = filters.kind !== '' || filters.person !== '';

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6">
            <Head title={t('log.title')} />
            <PageHeader title={t('log.title')} description={t('log.intro')} />

            <SearchForm
                action={changeLog.url()}
                className="flex flex-wrap items-end gap-3"
            >
                <Field label={t('log.kind')} className="min-w-40">
                    {(control) => (
                        <Select
                            {...control}
                            name="kind"
                            defaultValue={filters.kind}
                        >
                            <option value="">{t('rooms.any')}</option>
                            {kinds.map((kind) => (
                                <option key={kind} value={kind}>
                                    {t(`log.kind_${kind}`)}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
                <Field label={t('log.person')} className="min-w-40">
                    {(control) => (
                        <Select
                            {...control}
                            name="person"
                            defaultValue={filters.person}
                        >
                            <option value="">{t('rooms.any')}</option>
                            {people.map(({ id, name }) => (
                                <option key={id} value={id}>
                                    {name}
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

            <div className="space-y-3">
                <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <p role="status" className="text-muted-foreground">
                        {entries.total > 0
                            ? tn('log.count', entries.total)
                            : filtered
                              ? t('log.none_found')
                              : t('log.none_yet')}
                    </p>
                    {filtered && (
                        <Link
                            href={changeLog()}
                            className="underline underline-offset-4"
                        >
                            {t('log.clear')}
                        </Link>
                    )}
                </div>

                {entries.data.length > 0 && (
                    <DataTable
                        caption={t('log.title')}
                        rows={entries.data}
                        rowKey={({ id }) => id}
                        columns={[
                            {
                                header: t('log.when'),
                                cell: ({ at }) => (
                                    <time
                                        dateTime={at}
                                        className="whitespace-nowrap tabular-nums"
                                    >
                                        {moment(at)}
                                    </time>
                                ),
                            },
                            {
                                header: t('log.what'),
                                cell: (entry) => <Subject entry={entry} />,
                            },
                            {
                                header: t('log.changes'),
                                cell: (entry) => <Changes entry={entry} />,
                            },
                            {
                                header: t('log.by'),
                                cell: ({ by }) =>
                                    by
                                        ? (by.name ?? t('log.deleted_account'))
                                        : t('log.command'),
                            },
                        ]}
                    />
                )}

                <Pagination page={entries} />
            </div>
        </div>
    );
}

/** What to call something without a name. There is only one of the others. */
const nameless: Partial<Record<Kind, MessageKey>> = {
    building: 'log.unnamed',
    user: 'log.deleted_name',
};

function Subject({ entry }: { entry: Entry }) {
    const { kind, name, mode, schedule, event, source } = entry;

    return (
        <span className="min-w-0">
            {t(`log.kind_${kind}`)}{' '}
            {kind === 'room' ? (
                <span className="plate">{name}</span>
            ) : (
                <span className="font-medium break-words">
                    {name ?? (nameless[kind] && t(nameless[kind]))}
                </span>
            )}
            {mode && `, ${t(`travel.mode_${mode}`)}`}
            {schedule && ` ${t('log.in_schedule', { name: schedule })}`}
            <span className="block text-muted-foreground">
                {t(`log.${event}`)}
                {source === 'import' && ` ${t('log.with_file')}`}
            </span>
        </span>
    );
}

function Changes({ entry }: { entry: Entry }) {
    const { kind, event, redrawn, changes } = entry;

    if (event === 'updated') {
        return (
            <ChangeList
                changes={[
                    ...changesInWords(fields[kind], changes),
                    ...(redrawn
                        ? [{ label: t('log.outline'), text: t('log.redrawn') }]
                        : []),
                ]}
            />
        );
    }

    const values = valuesInWords(fields[kind], changes);

    return values.length > 0 ? (
        <details className="min-w-0">
            <summary className="w-fit cursor-pointer underline-offset-4 hover:underline pointer-coarse:-my-1.5 pointer-coarse:py-1.5">
                {t('log.values')}
            </summary>
            <ChangeList changes={values} />
        </details>
    ) : null;
}

ChangeLog.layout = () => ({
    breadcrumbs: [{ title: t('log.title'), href: changeLog() }],
});
