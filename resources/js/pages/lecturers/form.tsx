import { Head } from '@inertiajs/react';
import LecturerController from '@/actions/App/Http/Controllers/Academic/LecturerController';
import { DayOptions } from '@/components/days';
import { DeleteDialog } from '@/components/delete-dialog';
import { Field } from '@/components/field';
import { FormSection } from '@/components/form-section';
import { PageForm } from '@/components/page-form';
import { PageHeader } from '@/components/page-header';
import { Rows } from '@/components/rows';
import { TimeRange } from '@/components/time-range';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { t } from '@/lib/i18n';
import { create, edit, index } from '@/routes/lecturers';
import type { WeeklyTime } from '@/schedules/types';

type Props = {
    /** Null for a new lecturer. */
    lecturer: {
        id: number;
        name: string;
        code: string | null;
        times: WeeklyTime[];
        version: string;
    } | null;
    /** The semester that the times are for. Null if there is none yet. */
    term: { id: number; name: string } | null;
};

const inTerm = (term: Props['term']) =>
    term ? { query: { term: term.id } } : {};

export default function LecturerForm({ lecturer, term }: Props) {
    const title = lecturer
        ? t('lecturers.edit', { name: lecturer.name })
        : t('lecturers.new');

    return (
        <div className="mx-auto w-full max-w-2xl space-y-6 p-4 sm:p-6">
            <Head title={title} />
            <PageHeader title={title}>
                {lecturer && (
                    <DeleteDialog
                        question={t('lecturers.delete_title', {
                            name: lecturer.name,
                        })}
                        note={t('lecturers.delete_note')}
                        answer={t('lecturers.delete')}
                        form={LecturerController.destroy.form(lecturer.id)}
                    />
                )}
            </PageHeader>

            <PageForm
                form={
                    lecturer
                        ? LecturerController.update.form(lecturer.id)
                        : LecturerController.store.form()
                }
                version={lecturer?.version}
                cancel={index(inTerm(term))}
            >
                {(errors) => (
                    <>
                        <div className="grid gap-6">
                            <Field
                                label={t('lecturers.name')}
                                hint={t('lecturers.name_hint')}
                                error={errors.name}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name="name"
                                        defaultValue={lecturer?.name}
                                        required
                                        maxLength={120}
                                        autoComplete="off"
                                        spellCheck={false}
                                    />
                                )}
                            </Field>
                            <Field
                                label={t('lecturers.code')}
                                hint={t('lecturers.code_hint')}
                                error={errors.code}
                                optional
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name="code"
                                        defaultValue={lecturer?.code ?? ''}
                                        maxLength={20}
                                        autoComplete="off"
                                        spellCheck={false}
                                        className="max-w-48"
                                    />
                                )}
                            </Field>
                        </div>
                        {term && (
                            <FormSection
                                title={t('lecturers.times')}
                                note={t('lecturers.times_note', {
                                    term: term.name,
                                })}
                            >
                                <input
                                    type="hidden"
                                    name="term_id"
                                    value={term.id}
                                />
                                <Rows
                                    name="times"
                                    rows={lecturer?.times ?? []}
                                    title={(number) =>
                                        t('lecturers.time_number', { number })
                                    }
                                    add={t('lecturers.time_add')}
                                    className="flex min-w-0 flex-wrap gap-3"
                                >
                                    {(time, field) => (
                                        <>
                                            <Field
                                                label={t('classes.day')}
                                                error={field('day').error}
                                                className="w-40"
                                            >
                                                {(control) => (
                                                    <Select
                                                        {...control}
                                                        name={field('day').name}
                                                        defaultValue={time?.day}
                                                        autoFocus={!time}
                                                    >
                                                        <DayOptions />
                                                    </Select>
                                                )}
                                            </Field>
                                            <TimeRange
                                                time={time}
                                                field={field}
                                            />
                                        </>
                                    )}
                                </Rows>
                            </FormSection>
                        )}
                    </>
                )}
            </PageForm>
        </div>
    );
}

LecturerForm.layout = ({ lecturer, term }: Props) => ({
    breadcrumbs: [
        { title: t('lecturers.title'), href: index(inTerm(term)) },
        lecturer
            ? { title: lecturer.name, href: edit(lecturer.id, inTerm(term)) }
            : { title: t('lecturers.new'), href: create(inTerm(term)) },
    ],
});
