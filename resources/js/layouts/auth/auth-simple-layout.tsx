import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { LanguageSwitcher } from '@/components/language-switcher';
import { PrototypeNotice } from '@/components/prototype-notice';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col">
            <PrototypeNotice />
            <header className="flex items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <Link href={home()} className="flex items-center gap-2">
                    <AppLogo />
                </Link>
                <LanguageSwitcher />
            </header>
            <main className="mx-auto w-full max-w-sm flex-1 px-4 py-10 sm:py-16">
                <h1 className="text-2xl font-semibold">{title}</h1>
                <p className="mt-1 mb-8 text-muted-foreground">{description}</p>
                <div className="space-y-6">{children}</div>
            </main>
        </div>
    );
}
