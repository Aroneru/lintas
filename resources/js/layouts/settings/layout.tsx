import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { t } from '@/lib/i18n';

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    // In here, because there's no language yet while the server loads this file.
    const items = [
        { title: t('settings.profile'), href: edit() },
        { title: t('settings.security'), href: editSecurity() },
        { title: t('settings.appearance'), href: editAppearance() },
    ];

    return (
        <div className="px-4 py-6">
            <PageHeader
                title={t('settings.title')}
                description={t('settings.intro')}
            />

            <div className="mt-8 flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav
                        className="flex flex-col space-y-1 space-x-0"
                        aria-label={t('settings.title')}
                    >
                        {items.map(({ title, href }) => (
                            <Button
                                key={toUrl(href)}
                                size="sm"
                                variant="ghost"
                                asChild
                                className="w-full justify-start aria-[current=page]:bg-muted"
                            >
                                <Link
                                    href={href}
                                    aria-current={
                                        isCurrentOrParentUrl(href)
                                            ? 'page'
                                            : undefined
                                    }
                                >
                                    {title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <hr className="my-6 lg:hidden" />

                <div className="flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
