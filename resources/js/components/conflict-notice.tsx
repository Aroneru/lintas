import { RefreshCw, TriangleAlert } from 'lucide-react';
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
        <div
            role="alert"
            className="space-y-3 rounded-md border border-warning-border bg-warning p-3 text-sm text-warning-foreground"
        >
            <p className="flex items-start gap-2">
                <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
                {message}
            </p>
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={onReload}
            >
                <RefreshCw aria-hidden />
                {t('common.load_latest')}
            </Button>
        </div>
    );
}
