import { Head } from '@inertiajs/react';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';

export default function Dashboard() {
    return (
        <div className="p-4 sm:p-6">
            <Head title={t('nav.dashboard')} />
            <h1 className="text-2xl font-semibold">{t('nav.dashboard')}</h1>
        </div>
    );
}

Dashboard.layout = () => ({
    breadcrumbs: [{ title: t('nav.dashboard'), href: dashboard() }],
});
