import { RefreshCw } from 'lucide-react';
import { Notice } from '@/components/notice';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

/** Someone else changed the same thing first. Nothing was saved. */
export function ConflictNotice({
    message,
    onReload,
}: {
    message: string;
    onReload: () => void;
}) {
    return (
        <Notice role="alert">
            <p>{message}</p>
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="my-2"
                onClick={onReload}
            >
                <RefreshCw aria-hidden />
                {t('common.load_latest')}
            </Button>
        </Notice>
    );
}
