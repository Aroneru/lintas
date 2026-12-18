import { Form, Head, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import { Field, FocusFirstError } from '@/components/field';
import Heading from '@/components/heading';
import { StatusMessage } from '@/components/status-message';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

export default function Profile({
    mustVerifyEmail,
    status,
}: {
    mustVerifyEmail: boolean;
    status?: string;
}) {
    const { user } = usePage().props.auth;

    return (
        <>
            <Head title={t('settings.profile')} />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('settings.profile')}
                    description={t('profile.intro')}
                />

                <Form
                    {...ProfileController.update.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <FocusFirstError errors={errors} />

                            <Field
                                label={t('profile.name')}
                                error={errors.name}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name="name"
                                        defaultValue={user.name}
                                        required
                                        autoComplete="name"
                                    />
                                )}
                            </Field>

                            <Field
                                label={t('login.email')}
                                error={errors.email}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="email"
                                        name="email"
                                        defaultValue={user.email}
                                        required
                                        autoComplete="username"
                                    />
                                )}
                            </Field>

                            {mustVerifyEmail &&
                                user.email_verified_at === null && (
                                    <p className="text-sm text-muted-foreground">
                                        {t('profile.unverified')}{' '}
                                        <TextLink href={send()} as="button">
                                            {t('profile.resend')}
                                        </TextLink>
                                    </p>
                                )}
                            {status === 'verification-link-sent' && (
                                <StatusMessage>
                                    {t('profile.sent')}
                                </StatusMessage>
                            )}

                            <Button
                                type="submit"
                                disabled={processing}
                                className="justify-self-start"
                            >
                                {t('common.save')}
                            </Button>
                        </>
                    )}
                </Form>
            </div>

            <DeleteUser />
        </>
    );
}

Profile.layout = () => ({
    breadcrumbs: [{ title: t('settings.profile'), href: edit() }],
});
