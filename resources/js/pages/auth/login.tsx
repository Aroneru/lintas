import { Form, Head } from '@inertiajs/react';
import { Field, FocusFirstError } from '@/components/field';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import { StatusMessage } from '@/components/status-message';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <>
            <Head title={t('login.title')} />

            {status && <StatusMessage>{status}</StatusMessage>}

            <div>
                <PasskeyVerify />

                <Form
                    {...store.form()}
                    resetOnSuccess={['password']}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <FocusFirstError errors={errors} />

                            <Field
                                label={t('login.email')}
                                error={errors.email}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="email"
                                        name="email"
                                        required
                                        autoFocus
                                        autoComplete="username"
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
                                        autoComplete="current-password"
                                    />
                                )}
                            </Field>

                            <label className="flex items-center gap-3 text-sm pointer-coarse:py-2">
                                <Checkbox name="remember" />
                                {t('login.remember')}
                            </label>

                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                {t('login.submit')}
                            </Button>
                        </>
                    )}
                </Form>
            </div>

            <div className="space-y-3 text-center text-sm">
                {canResetPassword && (
                    <TextLink href={request()}>{t('login.forgot')}</TextLink>
                )}
                <p className="text-muted-foreground">{t('login.no_account')}</p>
            </div>
        </>
    );
}

Login.layout = () => ({
    title: t('login.heading'),
    description: t('login.intro'),
});
