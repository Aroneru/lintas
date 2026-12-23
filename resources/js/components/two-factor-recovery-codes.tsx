import { Form } from '@inertiajs/react';
import { Eye, EyeOff, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';
import AlertError from '@/components/alert-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

type Props = {
    recoveryCodesList: string[];
    fetchRecoveryCodes: () => Promise<void>;
    errors: string[];
};

export default function TwoFactorRecoveryCodes({
    recoveryCodesList,
    fetchRecoveryCodes,
    errors,
}: Props) {
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        if (recoveryCodesList.length === 0) {
            void fetchRecoveryCodes();
        }
    }, [recoveryCodesList.length, fetchRecoveryCodes]);

    return (
        <section className="space-y-3">
            <h4 className="font-medium">{t('recovery.title')}</h4>
            <p className="text-sm text-muted-foreground">
                {t('recovery.intro')}
            </p>

            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setVisible(!visible)}
                    aria-expanded={visible}
                >
                    {visible ? <EyeOff aria-hidden /> : <Eye aria-hidden />}
                    {visible ? t('recovery.hide') : t('recovery.show')}
                </Button>

                {visible && recoveryCodesList.length > 0 && (
                    <Form
                        {...regenerateRecoveryCodes.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={fetchRecoveryCodes}
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="secondary"
                                disabled={processing}
                            >
                                <RefreshCw aria-hidden />
                                {t('recovery.regenerate')}
                            </Button>
                        )}
                    </Form>
                )}
            </div>

            {visible && errors.length > 0 && <AlertError errors={errors} />}

            {visible &&
                errors.length === 0 &&
                (recoveryCodesList.length > 0 ? (
                    <>
                        <ul
                            aria-label={t('recovery.title')}
                            className="grid gap-1 rounded-lg bg-muted p-4 font-mono text-sm"
                        >
                            {recoveryCodesList.map((code) => (
                                <li key={code}>{code}</li>
                            ))}
                        </ul>
                        <p className="text-sm text-muted-foreground">
                            {t('recovery.note')}
                        </p>
                    </>
                ) : (
                    <p className="flex items-center gap-2 text-sm">
                        <Spinner /> {t('recovery.loading')}
                    </p>
                ))}
        </section>
    );
}
