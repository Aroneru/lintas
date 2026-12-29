import { Head } from '@inertiajs/react';
import { List, Map, Rows3 } from 'lucide-react';
import type { ReactNode } from 'react';
import ScheduleController from '@/actions/App/Http/Controllers/Schedules/ScheduleController';
import { DeleteDialog } from '@/components/delete-dialog';
import { Notice } from '@/components/notice';
import { PageHeader } from '@/components/page-header';
import { PageTabs } from '@/components/page-tabs';
import { AuditBar } from '@/components/schedules/audit-bar';
import { moment } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { moves, show } from '@/routes/schedules';
import { index as classes } from '@/routes/schedules/classes';
import type { AuditResult, AuditState, Schedule } from '@/schedules/types';

/** What the pages about one schedule have in common. */
export function SchedulePage({
    schedule,
    audit,
    result,
    title,
    refresh,
    children,
}: {
    schedule: Schedule;
    audit: AuditState;
    result: AuditResult | null;
    /** What this page adds to the name of the schedule. */
    title: string;
    /** What else on this page changes when a check is done. */
    refresh: string[];
    children: ReactNode;
}) {
    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6">
            <Head title={`${title}: ${schedule.name}`} />
            <PageHeader title={schedule.name} description={about(schedule)}>
                <DeleteDialog
                    question={t('schedules.delete_title', {
                        name: schedule.name,
                    })}
                    note={t('schedules.delete_note')}
                    answer={t('schedules.delete')}
                    form={ScheduleController.destroy.form(schedule.id)}
                />
            </PageHeader>

            {schedule.synthetic && (
                <Notice>{t('schedules.synthetic_note')}</Notice>
            )}

            <div>
                <PageTabs
                    label={t('schedules.parts')}
                    tabs={[
                        {
                            title: t('problems.title'),
                            href: show(schedule.id),
                            icon: List,
                        },
                        {
                            title: t('moves.tab'),
                            href: moves(schedule.id),
                            icon: Map,
                        },
                        {
                            title: t('classes.title'),
                            href: classes(schedule.id),
                            icon: Rows3,
                        },
                    ]}
                />
                <AuditBar
                    schedule={schedule.id}
                    audit={audit}
                    result={result}
                    refresh={refresh}
                />
            </div>

            {children}
        </div>
    );
}

/** Such as "Semester Gasal 2026/2027, 306 kelas, ditambahkan 29 Des 2026". */
function about({ term, classes, added_at, added_by }: Schedule): string {
    return t(added_by === null ? 'schedules.about' : 'schedules.about_by', {
        term,
        classes: tn('schedules.count_classes', classes),
        date: moment(added_at),
        name: added_by ?? '',
    });
}
