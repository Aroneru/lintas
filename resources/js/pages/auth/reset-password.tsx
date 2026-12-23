import { Form, Head } from '@inertiajs/react';
import { Field, FocusFirstError } from '@/components/field';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    return (
        <>
            <Head title={t('reset.title')} />

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
                className="grid gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError errors={errors} />

                        <Field label={t('login.email')} error={errors.email}>
                            {(control) => (
                                <Input
                                    {...control}
                                    type="email"
                                    name="email"
                                    autoComplete="username"
                                    value={email}
                                    readOnly
                                />
                            )}
                        </Field>

                        <Field
                            label={t('login.password')}
                            error={errors.password}
                        >
                            {(control) => (
                                <PasswordInput
                                    {...control}
                                    name="password"
                                    required
                                    autoComplete="new-password"
                                    autoFocus
                                    passwordrules={passwordRules}
                                />
                            )}
                        </Field>

                        <Field
                            label={t('reset.repeat')}
                            error={errors.password_confirmation}
                        >
                            {(control) => (
                                <PasswordInput
                                    {...control}
                                    name="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                />
                            )}
                        </Field>

                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {t('reset.submit')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = () => ({
    title: t('reset.title'),
    description: t('reset.intro'),
});
