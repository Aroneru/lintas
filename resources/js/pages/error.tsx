import { Head, Link } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { PrototypeNotice } from '@/components/prototype-notice';
import { Button } from '@/components/ui/button';
import { useFocusTitle } from '@/hooks/use-focus-title';
import { t } from '@/lib/i18n';
import { dashboard, home } from '@/routes';

type Props = {
    status: 403 | 404 | 413 | 419 | 429 | 500 | 503;
    signedIn: boolean;
};

/** Shown instead of a page that can't be shown, see app/Http/ErrorPage.php. */
export default function ErrorPage({ status, signedIn }: Props) {
    const canRetry = [419, 429, 500, 503].includes(status);
    useFocusTitle();

    return (
        <div className="flex min-h-svh flex-col">
            <Head title={t(`errors.${status}_title`)} />
            <PrototypeNotice />
            <header className="px-4 py-3 sm:px-6">
                <Link
                    href={home()}
                    className="inline-flex items-center gap-2 rounded-md"
                >
                    <AppLogo />
                </Link>
            </header>
            <main className="mx-auto w-full max-w-xl flex-1 px-4 py-12 sm:px-6 sm:py-20">
                <h1
                    tabIndex={-1}
                    className="text-3xl leading-tight font-semibold"
                >
                    {t(`errors.${status}_title`)}
                </h1>
                <p className="mt-3 text-lg text-muted-foreground">
                    {t(`errors.${status}_text`)}
                </p>
                <div className="mt-8 flex flex-wrap gap-2">
                    {canRetry && (
                        <Button onClick={() => window.location.reload()}>
                            <RotateCw aria-hidden />
                            {t('errors.retry')}
                        </Button>
                    )}
                    <Button asChild variant={canRetry ? 'outline' : 'default'}>
                        <Link href={signedIn ? dashboard() : home()}>
                            {t(signedIn ? 'nav.dashboard' : 'errors.home')}
                        </Link>
                    </Button>
                </div>
            </main>
        </div>
    );
}
