import { useLeaveWarning } from '@/hooks/use-leave-warning';
import { t } from '@/lib/i18n';

/** Put this inside a form that fills a page. */
export function LeaveWarning({ when }: { when: boolean }) {
    useLeaveWarning(when, t('common.discard'));

    return null;
}
