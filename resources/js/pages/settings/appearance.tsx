import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';
import { t } from '@/lib/i18n';

export default function Appearance() {
    return (
        <>
            <Head title={t('settings.appearance')} />

            <h1 className="sr-only">{t('settings.appearance')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('settings.appearance')}
                    description={t('appearance.intro')}
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

Appearance.layout = () => ({
    breadcrumbs: [
        {
            title: t('settings.appearance'),
            href: editAppearance(),
        },
    ],
});
