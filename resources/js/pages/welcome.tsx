import { Head, Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { AppearanceButton } from '@/components/appearance-button';
import { LanguageSwitcher } from '@/components/language-switcher';
import { PrototypeNotice } from '@/components/prototype-notice';
import { Button } from '@/components/ui/button';
import { useFocusTitle } from '@/hooks/use-focus-title';
import { t } from '@/lib/i18n';
import { dashboard, login } from '@/routes';

/** The problem Lintas solves, drawn as one route with two stops. */
function GapExample() {
    return (
        <figure className="mt-12 border-t pt-8">
            <ol className="grid grid-cols-[auto_1fr_auto] items-center gap-x-3 sm:gap-x-5">
                <li className="contents">
                    <span className="text-3xl font-semibold tabular-nums sm:text-5xl">
                        15.50
                    </span>
                    <span
                        aria-hidden="true"
                        className="flex items-center text-primary"
                    >
                        <span className="size-4 shrink-0 rounded-full border-4 border-current bg-plate" />
                        <span className="h-1 flex-1 bg-current" />
                        <span className="size-4 shrink-0 rounded-full border-4 border-current bg-plate" />
                    </span>
                </li>
                <li className="text-3xl font-semibold tabular-nums sm:text-5xl">
                    16.00
                </li>
            </ol>
            <div className="mt-2 flex justify-between gap-6 text-sm sm:text-base">
                <p>{t('welcome.example_from')}</p>
                <p className="text-right">{t('welcome.example_to')}</p>
            </div>
            <figcaption className="mt-6 max-w-prose text-muted-foreground">
                {t('welcome.example_text')}
            </figcaption>
        </figure>
    );
}

export default function Welcome() {
    const { auth } = usePage().props;
    useFocusTitle();

    return (
        <div className="flex min-h-svh flex-col">
            <Head title={t('welcome.title')} />
            <PrototypeNotice />
            <header className="flex items-center justify-between gap-2 px-4 py-3 sm:px-6">
                <span className="flex items-center gap-2">
                    <AppLogo />
                </span>
                <div className="flex items-center gap-1">
                    <LanguageSwitcher />
                    <AppearanceButton className="-mr-2" />
                </div>
            </header>
            <main className="mx-auto w-full max-w-3xl flex-1 px-4 py-12 sm:px-6 sm:py-20">
                <h1
                    tabIndex={-1}
                    className="max-w-xl text-4xl leading-tight font-semibold sm:text-5xl"
                >
                    {t('welcome.heading')}
                </h1>
                <p className="mt-5 max-w-prose text-lg text-muted-foreground">
                    {t('welcome.intro')}
                </p>
                <Button asChild size="lg" className="mt-8">
                    <Link href={auth.user ? dashboard() : login()}>
                        {auth.user ? t('welcome.open') : t('login.submit')}
                    </Link>
                </Button>
                <GapExample />
            </main>
        </div>
    );
}
