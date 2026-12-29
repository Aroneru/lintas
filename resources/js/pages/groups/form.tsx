import { Head } from '@inertiajs/react';
import GroupController from '@/actions/App/Http/Controllers/Academic/GroupController';
import { DeleteDialog } from '@/components/delete-dialog';
import { Field, NumberField } from '@/components/field';
import { PageForm } from '@/components/page-form';
import { PageHeader } from '@/components/page-header';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { t } from '@/lib/i18n';
import { create, edit, index } from '@/routes/groups';

type Props = {
    /** Null for a new group. */
    group: {
        id: number;
        name: string;
        semester: number | null;
        /** "auto" for what its name says, or empty for a group on its own. */
        parent: number | 'auto' | '';
        version: string;
    } | null;
    term: { id: number; name: string };
    /** The groups that it can be a part of. */
    parents: { id: number; name: string }[];
};

export default function GroupForm({ group, term, parents }: Props) {
    const title = group
        ? t('groups.edit', { name: group.name })
        : t('groups.new');

    return (
        <div className="mx-auto w-full max-w-2xl space-y-6 p-4 sm:p-6">
            <Head title={title} />
            <PageHeader
                title={title}
                description={`${t('schedules.term')} ${term.name}`}
            >
                {group && (
                    <DeleteDialog
                        question={t('groups.delete_title', {
                            name: group.name,
                        })}
                        note={t('groups.delete_note')}
                        answer={t('groups.delete')}
                        form={GroupController.destroy.form(group.id)}
                    />
                )}
            </PageHeader>

            <PageForm
                form={
                    group
                        ? GroupController.update.form(group.id)
                        : GroupController.store.form()
                }
                version={group?.version}
                cancel={index({ query: { term: term.id } })}
                className="grid gap-6"
            >
                {(errors) => (
                    <>
                        <input type="hidden" name="term_id" value={term.id} />
                        <Field
                            label={t('groups.name')}
                            hint={t('groups.name_hint')}
                            error={errors.name}
                            className="max-w-md"
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="name"
                                    defaultValue={group?.name}
                                    required
                                    maxLength={60}
                                    autoComplete="off"
                                    spellCheck={false}
                                />
                            )}
                        </Field>
                        <NumberField
                            label={t('groups.semester')}
                            hint={t('groups.semester_hint')}
                            name="semester"
                            defaultValue={group?.semester ?? ''}
                            error={errors.semester}
                            min={1}
                            max={14}
                        />
                        <Field
                            label={t('groups.parent')}
                            hint={t('groups.parent_hint')}
                            error={errors.parent}
                        >
                            {(control) => (
                                <Select
                                    {...control}
                                    name="parent"
                                    defaultValue={group?.parent ?? 'auto'}
                                    className="sm:max-w-xs"
                                >
                                    <option value="auto">
                                        {t('groups.parent_by_name')}
                                    </option>
                                    <option value="">
                                        {t('groups.parent_none')}
                                    </option>
                                    {parents.map(({ id, name }) => (
                                        <option key={id} value={id}>
                                            {name}
                                        </option>
                                    ))}
                                </Select>
                            )}
                        </Field>
                    </>
                )}
            </PageForm>
        </div>
    );
}

GroupForm.layout = ({ group, term }: Props) => ({
    breadcrumbs: [
        { title: t('groups.title'), href: index({ query: { term: term.id } }) },
        group
            ? { title: group.name, href: edit(group.id) }
            : {
                  title: t('groups.new'),
                  href: create({ query: { term: term.id } }),
              },
    ],
});
