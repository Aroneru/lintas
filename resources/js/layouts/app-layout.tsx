import { usePage } from '@inertiajs/react';
import { Menu, PanelLeftClose, PanelLeftOpen } from 'lucide-react';
import { useState } from 'react';
import { AppMenu } from '@/components/app-menu';
import { AppearanceButton } from '@/components/appearance-button';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { PrototypeNotice } from '@/components/prototype-notice';
import { Button } from '@/components/ui/button';
import { Modal } from '@/components/ui/modal';
import { useFocusTitle } from '@/hooks/use-focus-title';
import { t } from '@/lib/i18n';
import type { AppLayoutProps } from '@/types';

const ONE_YEAR = 60 * 60 * 24 * 365;

/** Pages after logging in: the menu at the left, or behind a button on phones. */
export default function AppLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const [narrow, setNarrow] = useState(usePage().props.menuNarrow);
    const [menuOpen, setMenuOpen] = useState(false);
    const closeMenu = () => setMenuOpen(false);
    useFocusTitle();

    const resize = () => {
        // The server reads this, so the next page starts with the right width.
        document.cookie = `menu_narrow=${!narrow}; path=/; max-age=${ONE_YEAR}; samesite=lax`;
        setNarrow(!narrow);
    };

    return (
        <div className="flex min-h-svh">
            <a
                href="#content"
                className="sr-only rounded-md bg-primary px-4 py-2 text-primary-foreground focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"
            >
                {t('nav.skip')}
            </a>

            <div
                data-narrow={narrow || undefined}
                className="group/menu sticky top-0 z-10 flex h-svh w-60 shrink-0 flex-col border-r bg-sidebar text-sidebar-foreground data-narrow:w-21 max-md:hidden"
            >
                <AppMenu />
            </div>

            {menuOpen && (
                <Modal
                    aria-label={t('nav.main')}
                    onClose={closeMenu}
                    onClick={(event) => {
                        // The dark part next to the menu belongs to the dialog.
                        if (event.target === event.currentTarget) {
                            closeMenu();
                        }
                    }}
                    className="m-0 h-dvh max-h-none w-[min(18rem,80vw)] max-w-none border-r bg-sidebar text-sidebar-foreground transition-transform duration-200 backdrop:bg-black/60 starting:-translate-x-full"
                >
                    <div className="flex h-full flex-col">
                        <AppMenu onChoose={closeMenu} />
                    </div>
                </Modal>
            )}

            <div className="flex min-w-0 flex-1 flex-col overflow-x-clip">
                <header className="border-b">
                    <PrototypeNotice />
                    <div className="flex min-h-12 items-center gap-2 px-2 sm:px-3">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="md:hidden"
                            aria-haspopup="dialog"
                            onClick={() => setMenuOpen(true)}
                        >
                            <Menu aria-hidden />
                            <span className="sr-only">{t('nav.open')}</span>
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="max-md:hidden"
                            onClick={resize}
                        >
                            {narrow ? (
                                <PanelLeftOpen aria-hidden />
                            ) : (
                                <PanelLeftClose aria-hidden />
                            )}
                            <span className="sr-only">
                                {t(narrow ? 'nav.wider' : 'nav.narrower')}
                            </span>
                        </Button>
                        <Breadcrumbs items={breadcrumbs} />
                        <AppearanceButton className="ml-auto shrink-0" />
                    </div>
                </header>
                <main
                    id="content"
                    tabIndex={-1}
                    className="flex flex-1 flex-col outline-none"
                >
                    {children}
                </main>
            </div>
        </div>
    );
}
