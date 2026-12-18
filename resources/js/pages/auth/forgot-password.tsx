import { Form, Head } from '@inertiajs/react';
import { Field, FocusFirstError } from '@/components/field';
import { StatusMessage } from '@/components/status-message';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title={t('forgot.title')} />

            {status && <StatusMessage>{status}</StatusMessage>}

            <Form {...email.form()} className="grid gap-6">
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError errors={errors} />

                        <Field label={t('login.email')} error={errors.email}>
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

                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {t('forgot.submit')}
                        </Button>
                    </>
                )}
            </Form>

            <p className="text-center text-sm">
                <TextLink href={login()}>{t('forgot.back')}</TextLink>
            </p>
        </>
    );
}

ForgotPassword.layout = () => ({
    title: t('forgot.title'),
    description: t('forgot.intro'),
});
