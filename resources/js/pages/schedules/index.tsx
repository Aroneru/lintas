import { Head, Link } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { ScheduleTable } from '@/components/schedules/schedule-table';
import type { ScheduleRow } from '@/components/schedules/schedule-table';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { index } from '@/routes/schedules';
import { show as importSchedule } from '@/routes/schedules/import';
import type { Paginated } from '@/types';

export default function Schedules({
    schedules,
}: {
    /** The newest semester first, and in it the newest schedule. */
    schedules: Paginated<ScheduleRow>;
}) {
    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6">
            <Head title={t('schedules.title')} />
            <PageHeader title={t('schedules.title')}>
                <Button asChild>
                    <Link href={importSchedule()}>
                        <Upload aria-hidden />
                        {t('schedules.import_title')}
                    </Link>
                </Button>
            </PageHeader>

            {schedules.total === 0 ? (
                <p className="max-w-prose text-muted-foreground">
                    {t('schedules.none_yet')}
                </p>
            ) : (
                <ScheduleTable
                    caption={t('schedules.title')}
                    schedules={schedules.data}
                />
            )}
            <Pagination page={schedules} />
        </div>
    );
}

Schedules.layout = () => ({
    breadcrumbs: [{ title: t('schedules.title'), href: index() }],
});
