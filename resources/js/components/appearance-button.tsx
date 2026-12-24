import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { toggleAppearance } from '@/hooks/use-appearance';
import { t } from '@/lib/i18n';

/**
 * Switches between light and dark. The server can't know which of the two
 * someone's device uses. So the page has both, and CSS shows the right one
 * from the first moment, also to screen readers.
 */
export function AppearanceButton({ className }: { className?: string }) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            onClick={toggleAppearance}
            className={className}
        >
            <span className="contents dark:hidden">
                <Moon aria-hidden />
                <span className="sr-only">{t('appearance.to_dark')}</span>
            </span>
            <span className="hidden dark:contents">
                <Sun aria-hidden />
                <span className="sr-only">{t('appearance.to_light')}</span>
            </span>
        </Button>
    );
}
