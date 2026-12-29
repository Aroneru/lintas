import { Notice } from '@/components/notice';
import { UncheckedList } from '@/components/schedules/unchecked-list';
import { number } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { AuditResult } from '@/schedules/types';

/** How many problems of one kind are kept, see App\Scheduling\RunAudit. */
const MOST_OF_A_KIND = 1000;

/** Problems that the numbers of a result leave out. */
export function ResultLimits({
    schedule,
    result,
}: {
    /** Its id. */
    schedule: number;
    result: AuditResult;
}) {
    return (
        <>
            <UncheckedList unchecked={result.unchecked} schedule={schedule} />
            {result.capped && (
                <Notice>
                    {t('problems.capped', { most: number(MOST_OF_A_KIND) })}
                </Notice>
            )}
        </>
    );
}
