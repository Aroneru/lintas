import { Form, Head } from '@inertiajs/react';
import { StatusMessage } from '@/components/status-message';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title={t('verify.title')} />

            {status === 'verification-link-sent' && (
                <StatusMessage>{t('verify.sent')}</StatusMessage>
            )}

            <Form {...send.form()} className="grid">
                {({ processing }) => (
                    <Button type="submit" disabled={processing}>
                        {processing && <Spinner />}
                        {t('verify.resend')}
                    </Button>
                )}
            </Form>

            <p className="text-center text-sm">
                <TextLink href={logout()} as="button">
                    {t('nav.logout')}
                </TextLink>
            </p>
        </>
    );
}

VerifyEmail.layout = () => ({
    title: t('verify.title'),
    description: t('verify.intro'),
});
