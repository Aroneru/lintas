import type { ReactNode } from 'react';
import { Notice } from '@/components/notice';
import { t } from '@/lib/i18n';

/** Over a map without its background, for example without internet. */
export function TilesFailed({
    children,
    onRetry,
}: {
    /** What still works. */
    children: ReactNode;
    onRetry: () => void;
}) {
    return (
        <Notice className="max-w-md">
            {children}{' '}
            <button
                type="button"
                className="font-medium underline"
                onClick={onRetry}
            >
                {t('map.retry')}
            </button>
        </Notice>
    );
}
