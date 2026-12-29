import { t, tn } from '@/lib/i18n';
import type { AuditResult, AuditState } from '@/schedules/types';

const STATES = {
    waiting: 'audits.waiting',
    running: 'audits.running',
    failed: 'audits.failed',
} as const;

/** How far a check is. For one that is done, the result says more. */
export function stateInWords(audit: AuditState): string {
    if (audit === null) {
        return t('audits.never');
    }

    return audit.status === 'done' ? '' : t(STATES[audit.status]);
}

/** Such as "48 masalah di 306 kelas". */
export function resultInWords({ classes, problems }: AuditResult): string {
    const inClasses = { classes: tn('schedules.count_classes', classes) };

    return problems === 0
        ? t('problems.none', inClasses)
        : tn('problems.in_classes', problems, inClasses);
}

/** Such as "44 melanggar aturan, 4 terlalu mepet". */
export const levelsInWords = ({
    levels,
}: Pick<AuditResult, 'levels'>): string =>
    (['broken', 'tight', 'unknown'] as const)
        .filter((level) => levels[level] > 0)
        .map((level) => tn(`problems.count_${level}`, levels[level]))
        .join(', ');
