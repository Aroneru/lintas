import { Form, Head, Link, usePage } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import ScheduleImportController from '@/actions/App/Http/Controllers/Schedules/ScheduleImportController';
import { DataTable } from '@/components/data-table';
import { Field, FocusFirstError } from '@/components/field';
import {
    Line,
    Mistakes,
    More,
    UnusedColumns,
} from '@/components/import/result';
import { Steps } from '@/components/import/steps';
import { UploadForm } from '@/components/import/upload-form';
import { useAnswer } from '@/components/import/use-answer';
import { Notice } from '@/components/notice';
import { PageHeader } from '@/components/page-header';
import {
    ClassGroups,
    ClassName,
    ClassPlace,
    ClassTime,
} from '@/components/schedules/class-parts';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { t, tn } from '@/lib/i18n';
import { show, template } from '@/routes/schedules/import';
import type { DescribedClass, Unchecked } from '@/schedules/types';
import { groupsInWords } from '@/schedules/words';

type Term = { id: number; name: string };

/** A new name, with the known one that it looks like. */
type NewName = { name: string; similar: string | null };

type CheckedFile = {
    name: string;
    /** For the name of the schedule. */
    suggestion: string;
    term: string;
    term_id: number;
    /** Stands for exactly this result, so nobody saves another by accident. */
    fingerprint: string;
    /** Columns of the file that aren't in the template. */
    unused: string[];
    /** How many rows. The lists below stop after a while. */
    wrong: number;
    count: number;
    errors: ComponentProps<typeof Mistakes>['errors'];
    unchecked: Unchecked;
    new: {
        courses: NewName[];
        groups: (NewName & {
            semester: number | null;
            parent: string | null;
        })[];
        lecturers: NewName[];
        facilities: string[];
    };
    notes: { line: number; text: string }[];
    classes: (DescribedClass & { line: number; weeks: string | null })[];
};

export default function ImportSchedule({
    terms,
    file,
}: {
    /** The latest first. */
    terms: Term[];
    file: CheckedFile | null;
}) {
    const { errors } = usePage().props;
    const { heading, input, form } = useAnswer(file);
    const upload = (
        <UploadForm
            {...ScheduleImportController.store.form()}
            {...form}
            label={t('schedules.import_file')}
            input={input}
        >
            {(errors) => (
                <Field label={t('schedules.term')} error={errors.term_id}>
                    {(control) => (
                        <Select
                            {...control}
                            name="term_id"
                            defaultValue={file?.term_id}
                            required
                        >
                            {terms.map(({ id, name }) => (
                                <option key={id} value={id}>
                                    {name}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
            )}
        </UploadForm>
    );

    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6">
            <Head title={t('schedules.import_title')} />
            <PageHeader
                title={t('schedules.import_title')}
                description={file ? undefined : t('schedules.import_intro')}
            />

            {file === null ? (
                terms.length === 0 ? (
                    <Notice>{t('schedules.import_no_terms')}</Notice>
                ) : (
                    <Steps
                        template={(format) => template.url(format)}
                        fill={t('schedules.import_fill')}
                    >
                        {upload}
                    </Steps>
                )
            ) : (
                <section aria-labelledby="result" className="space-y-5">
                    {errors.fingerprint && (
                        <Notice role="alert">{errors.fingerprint}</Notice>
                    )}
                    <h2
                        id="result"
                        ref={heading}
                        tabIndex={-1}
                        aria-describedby="summary"
                        className="text-lg font-semibold break-words"
                    >
                        {t('import.result', { name: file.name })}
                    </h2>

                    {file.wrong > 0 ? (
                        <>
                            <Notice id="summary">
                                {tn('import.wrong', file.wrong)}
                            </Notice>
                            <UnusedColumns columns={file.unused} />
                            {upload}
                            <Mistakes
                                errors={file.errors}
                                wrong={file.wrong}
                                code={t('courses.code')}
                                codeClassName="font-medium"
                            />
                            <Notes notes={file.notes} />
                        </>
                    ) : (
                        <>
                            <p id="summary">
                                {tn('schedules.import_found', file.count, {
                                    term: file.term,
                                })}
                            </p>
                            <UncheckedList unchecked={file.unchecked} />
                            <UnusedColumns columns={file.unused} />
                            <SimilarNames added={file.new} />
                            <SaveForm {...form} file={file} />
                            <Added added={file.new} />
                            <Notes notes={file.notes} canSave />
                            <Classes file={file} />
                        </>
                    )}
                </section>
            )}
        </div>
    );
}

function SaveForm({
    file,
    ...form
}: ReturnType<typeof useAnswer>['form'] & { file: CheckedFile }) {
    return (
        <Form
            {...ScheduleImportController.update.form()}
            {...form}
            className="max-w-md space-y-4"
        >
            {({ errors, processing }) => (
                <>
                    <FocusFirstError errors={errors} />
                    <input
                        type="hidden"
                        name="fingerprint"
                        value={file.fingerprint}
                    />
                    <Field
                        label={t('schedules.name')}
                        hint={t('schedules.name_hint')}
                        error={errors.name}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                name="name"
                                defaultValue={file.suggestion}
                                maxLength={120}
                                required
                            />
                        )}
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {tn('schedules.import_save', file.count)}
                        </Button>
                        <Button variant="secondary" asChild>
                            <Link
                                href={ScheduleImportController.destroy()}
                                as="button"
                                {...form.options}
                                onStart={form.onStart}
                            >
                                {t('import.other_file')}
                            </Link>
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

/** Without a room or a group, some problems can't be found. */
function UncheckedList({ unchecked }: { unchecked: Unchecked }) {
    const missing = (
        ['time', 'room', 'size', 'groups', 'lecturers'] as const
    ).filter((what) => unchecked[what] > 0);

    return missing.length > 0 ? (
        <div className="space-y-1 text-sm">
            <p>{t('schedules.unchecked')}</p>
            <ul className="list-disc space-y-0.5 pl-5">
                {missing.map((what) => (
                    <li key={what}>
                        {tn(`schedules.unchecked_${what}`, unchecked[what])}
                    </li>
                ))}
            </ul>
        </div>
    ) : null;
}

/** Probably a typing mistake, but only people know. */
function SimilarNames({ added }: { added: CheckedFile['new'] }) {
    const similar = [
        ...added.courses.map((name) => ({ ...name, kind: 'course' as const })),
        ...added.groups.map(({ name, semester, similar }) => ({
            name: groupsInWords([[name, semester]]),
            similar: similar && groupsInWords([[similar, semester]]),
            kind: 'groups' as const,
        })),
        ...added.lecturers.map((name) => ({
            ...name,
            kind: 'lecturer' as const,
        })),
    ].filter(({ similar }) => similar !== null);

    return similar.length > 0 ? (
        <section className="space-y-2">
            <h3 className="font-semibold">{t('schedules.import_similar')}</h3>
            <Notice>
                {tn('schedules.import_similar_hint', similar.length)}
            </Notice>
            <DataTable
                caption={t('schedules.import_similar')}
                rows={similar}
                rowKey={({ kind, name }) => `${kind} ${name}`}
                columns={[
                    {
                        header: t('schedules.import_in_file'),
                        cell: ({ name }) => (
                            <span className="font-medium break-words">
                                {name}
                            </span>
                        ),
                    },
                    {
                        header: t('schedules.import_known'),
                        cell: ({ similar }) => (
                            <span className="min-w-0 break-words">
                                {similar}
                            </span>
                        ),
                    },
                    {
                        header: t('schedules.import_kind'),
                        cell: ({ kind }) => t(`schedules.${kind}`),
                    },
                ]}
            />
        </section>
    ) : null;
}

/** Every new name, folded: there are many the first time. */
function Added({ added }: { added: CheckedFile['new'] }) {
    const lists = [
        {
            title: tn('schedules.new_courses', added.courses.length),
            names: added.courses.map(({ name }) => name),
        },
        {
            title: tn('schedules.new_groups', added.groups.length),
            names: added.groups.map(({ name, semester, parent }) =>
                [
                    groupsInWords([[name, semester]]),
                    parent && t('groups.part_of', { name: parent }),
                ]
                    .filter(Boolean)
                    .join(', '),
            ),
        },
        {
            title: tn('schedules.new_lecturers', added.lecturers.length),
            names: added.lecturers.map(({ name }) => name),
        },
        {
            title: tn('schedules.new_facilities', added.facilities.length),
            names: added.facilities,
        },
    ].filter(({ names }) => names.length > 0);

    return lists.length > 0 ? (
        <section className="space-y-2">
            <h3 className="font-semibold">{t('schedules.import_added')}</h3>
            <div className="divide-y border-y text-sm">
                {lists.map(({ title, names }) => (
                    <details key={title}>
                        <summary className="cursor-pointer py-2 pointer-coarse:py-3">
                            {title}
                        </summary>
                        <ul className="gap-x-6 pb-3 pl-4 sm:columns-2">
                            {names.map((name) => (
                                <li
                                    key={name}
                                    className="break-inside-avoid py-0.5 break-words"
                                >
                                    {name}
                                </li>
                            ))}
                        </ul>
                    </details>
                ))}
            </div>
        </section>
    ) : null;
}

/** Hints that nobody has to follow. */
function Notes({
    notes,
    canSave = false,
}: {
    notes: CheckedFile['notes'];
    canSave?: boolean;
}) {
    return notes.length > 0 ? (
        <section className="space-y-2">
            <h3 className="font-semibold">{t('schedules.import_notes')}</h3>
            {canSave && (
                <p className="text-sm text-muted-foreground">
                    {t('schedules.import_notes_hint')}
                </p>
            )}
            <DataTable
                caption={t('schedules.import_notes')}
                rows={notes}
                rowKey={({ line, text }) => `${line} ${text}`}
                columns={[
                    {
                        header: t('import.row'),
                        cell: ({ line }) => <Line number={line} />,
                    },
                    {
                        header: t('schedules.note'),
                        cell: ({ text }) => (
                            <span className="min-w-0 break-words">{text}</span>
                        ),
                    },
                ]}
            />
        </section>
    ) : null;
}

function Classes({ file }: { file: CheckedFile }) {
    return (
        <section className="space-y-2">
            <h3 className="font-semibold">{t('schedules.import_classes')}</h3>
            <DataTable
                caption={t('schedules.import_classes')}
                rows={file.classes}
                rowKey={({ line }) => line}
                columns={[
                    {
                        header: t('import.row'),
                        cell: ({ line }) => <Line number={line} />,
                    },
                    {
                        header: t('schedules.course'),
                        cell: (row) => <ClassName {...row} />,
                    },
                    {
                        header: t('schedules.groups'),
                        cell: (row) =>
                            (row.groups.length > 0 || row.size !== null) && (
                                <ClassGroups {...row} />
                            ),
                    },
                    {
                        header: t('schedules.time'),
                        cell: (row) => <ClassTime {...row} />,
                    },
                    {
                        header: t('schedules.place'),
                        cell: (row) => <ClassPlace {...row} />,
                    },
                ]}
            />
            <More count={file.count - file.classes.length} />
        </section>
    );
}

ImportSchedule.layout = () => ({
    breadcrumbs: [{ title: t('schedules.import_title'), href: show() }],
});
