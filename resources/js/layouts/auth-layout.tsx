import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLogo from '@/components/app-logo';
import { AppearanceButton } from '@/components/appearance-button';
import { LanguageSwitcher } from '@/components/language-switcher';
import { PrototypeNotice } from '@/components/prototype-notice';
import { useFocusTitle } from '@/hooks/use-focus-title';
import { home } from '@/routes';

/** Logging in, resetting a password and the like. */
export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: ReactNode;
}) {
    useFocusTitle();

    return (
        <div className="flex min-h-svh flex-col">
            <PrototypeNotice />
            <header className="flex items-center justify-between gap-2 px-4 py-3 sm:px-6">
                <Link href={home()} className="flex items-center gap-2">
                    <AppLogo />
                </Link>
                <div className="flex items-center gap-1">
                    <LanguageSwitcher />
                    <AppearanceButton className="-mr-2" />
                </div>
            </header>
            <main className="mx-auto w-full max-w-sm flex-1 px-4 py-10 sm:py-16">
                <h1 tabIndex={-1} className="text-2xl font-semibold">
                    {title}
                </h1>
                <p className="mt-1 mb-8 text-muted-foreground">{description}</p>
                <div className="space-y-6">{children}</div>
            </main>
        </div>
    );
}
