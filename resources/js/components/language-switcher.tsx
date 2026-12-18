import { router } from '@inertiajs/react';
import { locale, t } from '@/lib/i18n';
import type { Locale } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { update } from '@/routes/locale';

const languages: { code: Locale; name: string }[] = [
    { code: 'id', name: 'Indonesia' },
    { code: 'en', name: 'English' },
];

export function LanguageSwitcher({ className }: { className?: string }) {
    const choose = (code: Locale) => {
        router.put(
            update(),
            { locale: code },
            // Each language is its own file, so the page has to load again.
            { onSuccess: () => window.location.reload() },
        );
    };

    return (
        <div
            role="group"
            aria-label={t('app.language')}
            className={cn('inline-flex text-sm', className)}
        >
            {languages.map(({ code, name }) => (
                <button
                    key={code}
                    type="button"
                    lang={code}
                    aria-pressed={code === locale()}
                    onClick={() => choose(code)}
                    className="min-h-8 border-y border-r px-3 first:rounded-l-md first:border-l last:rounded-r-md aria-pressed:bg-accent aria-pressed:font-semibold aria-pressed:text-accent-foreground pointer-coarse:min-h-11"
                >
                    {name}
                </button>
            ))}
        </div>
    );
}
