import { t } from '@/lib/i18n';

/** Shown on every page, because this isn't an official IPB system. */
export function PrototypeNotice() {
    return (
        <p className="border-b bg-muted px-4 py-1.5 text-center text-xs font-medium text-muted-foreground">
            {t('app.notice')}
        </p>
    );
}
