import { Form, Head, Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { List, Map, Trash2 } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import ScheduleController from '@/actions/App/Http/Controllers/Schedules/ScheduleController';
import { Notice } from '@/components/notice';
import { PageHeader } from '@/components/page-header';
import { AuditBar } from '@/components/schedules/audit-bar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { moment } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { moves, show } from '@/routes/schedules';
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
                <DeleteSchedule schedule={schedule} />
            </PageHeader>

            {schedule.synthetic && (
                <Notice>{t('schedules.synthetic_note')}</Notice>
            )}

            <div>
                <nav
                    aria-label={t('schedules.parts')}
                    className="flex gap-1 border-b"
                >
                    <Part href={show(schedule.id)} icon={List}>
                        {t('problems.title')}
                    </Part>
                    <Part href={moves(schedule.id)} icon={Map}>
                        {t('moves.tab')}
                    </Part>
                </nav>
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

function Part({
    href,
    icon: Icon,
    children,
}: {
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
    children: ReactNode;
}) {
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <Link
            href={href}
            prefetch
            aria-current={isCurrentUrl(href) ? 'page' : undefined}
            className="-mb-px flex min-h-10 items-center gap-2 border-b-3 border-transparent px-3 text-sm -outline-offset-2 hover:border-input aria-[current=page]:border-primary aria-[current=page]:font-semibold pointer-coarse:min-h-11"
        >
            <Icon aria-hidden className="size-4 shrink-0" />
            {children}
        </Link>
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

function DeleteSchedule({ schedule }: { schedule: Schedule }) {
    return (
        <Dialog>
            <DialogTrigger>
                <Button variant="ghost">
                    <Trash2 aria-hidden />
                    {t('common.delete')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {t('schedules.delete_title', { name: schedule.name })}
                </DialogTitle>
                <DialogDescription>
                    {t('schedules.delete_note')}
                </DialogDescription>
                <Form {...ScheduleController.destroy.form(schedule.id)}>
                    {({ processing }) => (
                        <DialogFooter>
                            <DialogClose>
                                <Button type="button" variant="secondary">
                                    {t('common.cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                            >
                                {t('schedules.delete')}
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
