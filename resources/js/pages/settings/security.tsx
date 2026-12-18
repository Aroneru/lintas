import { Form, Head } from '@inertiajs/react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import { Field, FocusFirstError } from '@/components/field';
import Heading from '@/components/heading';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { edit } from '@/routes/security';

type Props = ManagePasskeysProps &
    ManageTwoFactorProps & { passwordRules: string };

export default function Security(props: Props) {
    return (
        <>
            <Head title={t('settings.security')} />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('security.password_title')}
                    description={t('security.password_intro')}
                />

                <Form
                    {...SecurityController.update.form()}
                    options={{ preserveScroll: true }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    className="grid gap-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <FocusFirstError errors={errors} />

                            <Field
                                label={t('security.current')}
                                error={errors.current_password}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        name="current_password"
                                        required
                                        autoComplete="current-password"
                                    />
                                )}
                            </Field>

                            <Field
                                label={t('security.new')}
                                error={errors.password}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        name="password"
                                        required
                                        autoComplete="new-password"
                                        passwordrules={props.passwordRules}
                                    />
                                )}
                            </Field>

                            <Field
                                label={t('security.repeat')}
                                error={errors.password_confirmation}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        name="password_confirmation"
                                        required
                                        autoComplete="new-password"
                                        passwordrules={props.passwordRules}
                                    />
                                )}
                            </Field>

                            <Button
                                type="submit"
                                disabled={processing}
                                className="justify-self-start"
                            >
                                {t('security.password_title')}
                            </Button>
                        </>
                    )}
                </Form>
            </div>

            <ManageTwoFactor
                canManageTwoFactor={props.canManageTwoFactor}
                requiresConfirmation={props.requiresConfirmation}
                twoFactorEnabled={props.twoFactorEnabled}
            />

            <ManagePasskeys
                canManagePasskeys={props.canManagePasskeys}
                passkeys={props.passkeys}
            />
        </>
    );
}

Security.layout = () => ({
    breadcrumbs: [{ title: t('settings.security'), href: edit() }],
});
