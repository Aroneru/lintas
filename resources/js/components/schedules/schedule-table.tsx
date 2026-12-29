import { Link } from '@inertiajs/react';
import { DataTable } from '@/components/data-table';
import { moment, number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { show } from '@/routes/schedules';
import { stateInWords } from '@/schedules/audits';
import type { AuditState, Schedule } from '@/schedules/types';

export type ScheduleRow = Schedule & {
    audit: AuditState;
    /** How many the latest finished check found. */
    problems: number | null;
};

/** Schedules, and what is wrong with each of them. */
export function ScheduleTable({
    caption,
    schedules,
}: {
    caption: string;
    schedules: ScheduleRow[];
}) {
    return (
        <DataTable
            caption={caption}
            rows={schedules}
            rowKey={({ id }) => id}
            columns={[
                {
                    header: t('schedules.name'),
                    cell: ({ id, name }) => (
                        <Link
                            href={show(id)}
                            className="min-w-0 font-medium break-words underline-offset-4 hover:underline pointer-coarse:py-1"
                        >
                            {name}
                        </Link>
                    ),
                },
                {
                    header: t('schedules.term'),
                    cell: ({ term }) => term,
                },
                {
                    header: t('schedules.classes'),
                    align: 'right',
                    cell: ({ classes }) => number(classes),
                },
                {
                    header: t('schedules.check'),
                    cell: ({ audit, problems }) =>
                        audit?.status !== 'done' || problems === null
                            ? stateInWords(audit)
                            : problems === 0
                              ? t('problems.none_here')
                              : tn('problems.count', problems),
                },
                {
                    header: t('schedules.added'),
                    cell: ({ added_at, added_by }) => (
                        <span className="min-w-0">
                            <span className="whitespace-nowrap">
                                {moment(added_at)}
                            </span>
                            {added_by !== null && (
                                <span className="block break-words text-muted-foreground">
                                    {added_by}
                                </span>
                            )}
                        </span>
                    ),
                },
            ]}
        />
    );
}
