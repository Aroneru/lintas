import { Form, Head, usePage } from '@inertiajs/react';
import { Pencil, Search, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/UserController';
import { DataTable } from '@/components/data-table';
import { CheckboxGroup, Field, FocusFirstError } from '@/components/field';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { t, tn } from '@/lib/i18n';
import { index } from '@/routes/users';
import type { Paginated } from '@/types';

type Role =
    | 'student'
    | 'lecturer'
    | 'department_admin'
    | 'scheduler'
    | 'room_manager'
    | 'super_admin';

type Account = {
    id: number;
    name: string;
    email: string;
    verified: boolean;
    roles: Role[];
};

type Props = {
    users: Paginated<Account>;
    search: string;
    roles: Role[];
};

type OpenDialog =
    | { type: 'create' }
    | { type: 'edit' | 'delete'; user: Account }
    | null;

export default function Users({ users, search, roles }: Props) {
    const me = usePage().props.auth.user;
    const [dialog, setDialog] = useState<OpenDialog>(null);
    const close = () => setDialog(null);

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6">
            <Head title={t('users.title')} />

            <PageHeader title={t('users.title')}>
                <Button onClick={() => setDialog({ type: 'create' })}>
                    <UserPlus aria-hidden />
                    {t('users.add')}
                </Button>
            </PageHeader>

            <search>
                <Form
                    key={search}
                    {...index.form()}
                    options={{ preserveState: true }}
                    className="flex max-w-md items-end gap-2"
                >
                    <Field label={t('users.search')} className="flex-1">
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
                    <Button type="submit" variant="secondary">
                        <Search aria-hidden />
                        {t('common.search')}
                    </Button>
                </Form>
            </search>

            <div className="space-y-3">
                <p role="status" className="text-sm text-muted-foreground">
                    {users.total === 0
                        ? t('users.none_found', { search })
                        : tn('users.count', users.total)}
                </p>

                {users.data.length > 0 && (
                    <DataTable
                        caption={t('users.title')}
                        rows={users.data}
                        rowKey={(user) => user.id}
                        columns={[
                            {
                                header: t('users.name'),
                                cell: (user) => (
                                    <span className="font-medium">
                                        {user.name}
                                    </span>
                                ),
                            },
                            {
                                header: t('users.email'),
                                cell: (user) => (
                                    <span className="min-w-0 break-all">
                                        {user.email}
                                    </span>
                                ),
                            },
                            {
                                header: t('users.roles'),
                                cell: (user) =>
                                    user.roles
                                        .map((role) => t(`roles.${role}`))
                                        .join(', '),
                            },
                            {
                                header: t('users.status'),
                                cell: (user) =>
                                    user.verified
                                        ? t('users.active')
                                        : t('users.unverified'),
                            },
                            {
                                header: t('common.actions'),
                                hideHeader: true,
                                align: 'right',
                                cell: (user) => (
                                    <span className="inline-flex gap-1 @max-2xl:mt-2 @max-2xl:-ml-2">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                setDialog({
                                                    type: 'edit',
                                                    user,
                                                })
                                            }
                                        >
                                            <Pencil aria-hidden />
                                            {t('common.edit')}
                                            <span className="sr-only">
                                                {user.name}
                                            </span>
                                        </Button>
                                        {user.id !== me.id && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    setDialog({
                                                        type: 'delete',
                                                        user,
                                                    })
                                                }
                                            >
                                                <Trash2 aria-hidden />
                                                {t('common.delete')}
                                                <span className="sr-only">
                                                    {user.name}
                                                </span>
                                            </Button>
                                        )}
                                    </span>
                                ),
                            },
                        ]}
                    />
                )}

                <Pagination page={users} />
            </div>

            <Dialog
                open={dialog !== null}
                onOpenChange={(open) => !open && close()}
            >
                <DialogContent>
                    {dialog?.type === 'create' && (
                        <>
                            <DialogTitle>{t('users.add')}</DialogTitle>
                            <DialogDescription>
                                {t('users.add_intro')}
                            </DialogDescription>
                            <AccountForm roles={roles} onSaved={close} />
                        </>
                    )}
                    {dialog?.type === 'edit' && (
                        <>
                            <DialogTitle>
                                {t('users.edit_named', {
                                    name: dialog.user.name,
                                })}
                            </DialogTitle>
                            <DialogDescription className="sr-only">
                                {t('users.edit')}
                            </DialogDescription>
                            <AccountForm
                                user={dialog.user}
                                roles={roles}
                                onSaved={close}
                            />
                        </>
                    )}
                    {dialog?.type === 'delete' && (
                        <DeleteAccount user={dialog.user} onDeleted={close} />
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}

function AccountForm({
    user,
    roles,
    onSaved,
}: {
    user?: Account;
    roles: Role[];
    onSaved: () => void;
}) {
    return (
        <Form
            {...(user
                ? UserController.update.form(user.id)
                : UserController.store.form())}
            options={{ preserveScroll: true, preserveState: true }}
            onSuccess={onSaved}
            className="grid gap-5"
        >
            {({ processing, errors }) => (
                <>
                    <FocusFirstError errors={errors} />

                    <Field label={t('users.name')} error={errors.name}>
                        {(control) => (
                            <Input
                                {...control}
                                name="name"
                                defaultValue={user?.name}
                                required
                                maxLength={255}
                                autoComplete="off"
                            />
                        )}
                    </Field>

                    <Field
                        label={t('users.email')}
                        hint={user && t('users.email_changed_hint')}
                        error={errors.email}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="email"
                                name="email"
                                defaultValue={user?.email}
                                required
                                maxLength={255}
                                autoComplete="off"
                            />
                        )}
                    </Field>

                    <CheckboxGroup
                        label={t('users.roles')}
                        name="roles"
                        options={roles.map((role) => ({
                            value: role,
                            label: t(`roles.${role}`),
                            hint: t(`roles.${role}_hint`),
                        }))}
                        selected={user?.roles ?? []}
                        error={errors.roles}
                    />

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                {t('common.cancel')}
                            </Button>
                        </DialogClose>
                        <Button type="submit" disabled={processing}>
                            {user ? t('common.save') : t('users.create')}
                        </Button>
                    </DialogFooter>
                </>
            )}
        </Form>
    );
}

function DeleteAccount({
    user,
    onDeleted,
}: {
    user: Account;
    onDeleted: () => void;
}) {
    return (
        <>
            <DialogTitle>
                {t('users.delete_question', { name: user.name })}
            </DialogTitle>
            <DialogDescription>{t('users.delete_text')}</DialogDescription>
            <Form
                {...UserController.destroy.form(user.id)}
                options={{ preserveScroll: true, preserveState: true }}
                onSuccess={onDeleted}
                className="grid gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        <InputError message={errors.user} role="alert" />
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    {t('common.cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                            >
                                {t('users.delete')}
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </Form>
        </>
    );
}

Users.layout = () => ({
    breadcrumbs: [{ title: t('users.title'), href: index() }],
});
