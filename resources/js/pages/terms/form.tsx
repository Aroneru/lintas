import { Head } from '@inertiajs/react';
import TermController from '@/actions/App/Http/Controllers/Academic/TermController';
import { DeleteDialog } from '@/components/delete-dialog';
import { Field } from '@/components/field';
import { FormSection } from '@/components/form-section';
import { PageForm } from '@/components/page-form';
import { PageHeader } from '@/components/page-header';
import { Rows } from '@/components/rows';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { edit as rules } from '@/routes/rules';
import { create, edit, index } from '@/routes/terms';
import type { TermDates } from '@/schedules/types';

type Holiday = {
    /** Such as "2026-08-17". */
    date: string;
    name: string;
    /** The day that gets its classes, or empty. */
    replaced_on: string;
};

type Props = {
    /** Null for a new semester. */
    term:
        | (TermDates & {
              id: number;
              name: string;
              holidays: Holiday[];
              version: string;
          })
        | null;
};

export default function TermForm({ term }: Props) {
    const title = term ? t('terms.edit', { name: term.name }) : t('terms.new');

    return (
        <div className="mx-auto w-full max-w-2xl space-y-6 p-4 sm:p-6">
            <Head title={title} />
            <PageHeader title={title}>
                {term && (
                    <DeleteDialog
                        question={t('terms.delete_title', { name: term.name })}
                        note={t('terms.delete_note')}
                        answer={t('terms.delete')}
                        form={TermController.destroy.form(term.id)}
                    />
                )}
            </PageHeader>

            <PageForm
                form={
                    term
                        ? TermController.update.form(term.id)
                        : TermController.store.form()
                }
                version={term?.version}
                cancel={index()}
            >
                {(errors) => {
                    /** A field for one of the dates. */
                    const date = (name: keyof TermDates) => (
                        <DateField
                            key={name}
                            label={t(`terms.${name}`)}
                            name={name}
                            error={errors[name]}
                            defaultValue={term?.[name]}
                            required
                        />
                    );

                    return (
                        <>
                            <div className="grid gap-6">
                                <Field
                                    label={t('terms.name')}
                                    hint={t('terms.name_hint')}
                                    error={errors.name}
                                    className="max-w-xs"
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            name="name"
                                            defaultValue={term?.name}
                                            required
                                            maxLength={60}
                                            autoComplete="off"
                                        />
                                    )}
                                </Field>
                                {date('starts_on')}
                                <div className="flex flex-wrap gap-x-4 gap-y-6">
                                    {date('midterm_from')}
                                    {date('midterm_until')}
                                </div>
                                <div className="flex flex-wrap gap-x-4 gap-y-6">
                                    {date('finals_from')}
                                    {date('finals_until')}
                                </div>
                            </div>

                            <FormSection
                                title={t('terms.holidays')}
                                note={t('terms.holidays_note')}
                            >
                                <Holidays holidays={term?.holidays ?? []} />
                            </FormSection>
                        </>
                    );
                }}
            </PageForm>
        </div>
    );
}

function Holidays({ holidays }: { holidays: Holiday[] }) {
    return (
        <Rows
            name="holidays"
            rows={holidays}
            title={(number) => t('terms.holiday_number', { number })}
            add={t('terms.holiday_add')}
            className="flex min-w-0 flex-1 flex-wrap gap-3 border-l-3 pb-1 pl-4"
        >
            {(holiday, field) => (
                <>
                    <DateField
                        label={t('terms.holiday_date')}
                        {...field('date')}
                        defaultValue={holiday?.date}
                        required
                        autoFocus={!holiday}
                    />
                    <Field
                        label={t('terms.name')}
                        error={field('name').error}
                        className="min-w-48 flex-1"
                    >
                        {(control) => (
                            <Input
                                {...control}
                                name={field('name').name}
                                defaultValue={holiday?.name}
                                required
                                maxLength={100}
                                autoComplete="off"
                            />
                        )}
                    </Field>
                    <DateField
                        label={t('terms.holiday_moved')}
                        {...field('replaced_on')}
                        defaultValue={holiday?.replaced_on}
                    />
                </>
            )}
        </Rows>
    );
}

function DateField({
    label,
    error,
    ...input
}: {
    label: string;
    name: string;
    error: string | undefined;
    defaultValue: string | undefined;
    required?: boolean;
    autoFocus?: boolean;
}) {
    return (
        <Field
            label={label}
            error={error}
            optional={!input.required}
            className="min-w-44"
        >
            {(control) => (
                <Input
                    {...control}
                    type="date"
                    {...input}
                    className="max-w-44"
                />
            )}
        </Field>
    );
}

TermForm.layout = ({ term }: Props) => ({
    breadcrumbs: [
        { title: t('rules.title'), href: rules() },
        { title: t('terms.title'), href: index() },
        term
            ? { title: term.name, href: edit(term.id) }
            : { title: t('terms.new'), href: create() },
    ],
});
