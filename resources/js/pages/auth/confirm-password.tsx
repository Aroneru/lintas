import { Form, Head } from '@inertiajs/react';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import { Field, FocusFirstError } from '@/components/field';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { store } from '@/routes/password/confirm';

export default function ConfirmPassword() {
    return (
        <div>
            <Head title={t('confirm.title')} />

            <PasskeyVerify
                routes={{
                    options: confirmOptions(),
                    submit: confirmStore(),
                }}
                label={t('confirm.passkey')}
                loadingLabel={t('confirm.loading')}
                separator={t('confirm.or')}
            />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="grid gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError errors={errors} />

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
                                    autoFocus
                                />
                            )}
                        </Field>

                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {t('confirm.title')}
                        </Button>
                    </>
                )}
            </Form>
        </div>
    );
}

ConfirmPassword.layout = () => ({
    title: t('confirm.title'),
    description: t('confirm.intro'),
});
