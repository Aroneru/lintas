import { Link, router, usePage } from '@inertiajs/react';
import { ChevronUp, LogOut, Settings } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { LanguageSwitcher } from '@/components/language-switcher';
import { UserInfo } from '@/components/user-info';
import { t } from '@/lib/i18n';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

const row =
    'flex min-h-9 w-full items-center gap-2.5 rounded-md px-2.5 text-left hover:bg-accent hover:text-accent-foreground pointer-coarse:min-h-11';

/** Your name, which opens a small panel with your settings and logging out. */
export function UserMenu({ onChoose }: { onChoose?: () => void }) {
    const { user } = usePage().props.auth;
    const [open, setOpen] = useState(false);
    const panelId = useId();
    const root = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        const closeOutside = (event: Event) => {
            if (!root.current?.contains(event.target as Node)) {
                setOpen(false);
            }
        };

        document.addEventListener('pointerdown', closeOutside);
        document.addEventListener('focusin', closeOutside);

        return () => {
            document.removeEventListener('pointerdown', closeOutside);
            document.removeEventListener('focusin', closeOutside);
        };
    }, [open]);

    const choose = () => {
        setOpen(false);
        onChoose?.();
    };

    return (
        <div
            ref={root}
            className="relative text-sm"
            onKeyDown={(event) => {
                if (event.key === 'Escape' && open) {
                    // On a phone this is inside a dialog, which would close too.
                    event.preventDefault();
                    setOpen(false);
                    button.current?.focus();
                }
            }}
        >
            {open && (
                <div
                    id={panelId}
                    className="absolute inset-x-0 bottom-full z-10 mb-1 divide-y rounded-lg border bg-popover text-popover-foreground shadow-md group-data-narrow/menu:right-auto group-data-narrow/menu:w-64"
                >
                    <p className="p-3">
                        <span className="block font-medium break-words">
                            {user.name}
                        </span>
                        <span className="block break-words text-muted-foreground">
                            {user.email}
                        </span>
                    </p>
                    <div className="p-1">
                        <Link
                            href={edit()}
                            prefetch
                            onClick={choose}
                            className={row}
                        >
                            <Settings aria-hidden className="size-4" />
                            {t('nav.settings')}
                        </Link>
                    </div>
                    <div className="p-3">
                        <LanguageSwitcher />
                    </div>
                    <div className="p-1">
                        <Link
                            href={logout()}
                            as="button"
                            onClick={() => {
                                choose();
                                // Pages that were fetched ahead of time.
                                router.flushAll();
                            }}
                            className={row}
                        >
                            <LogOut aria-hidden className="size-4" />
                            {t('nav.logout')}
                        </Link>
                    </div>
                </div>
            )}

            <button
                ref={button}
                type="button"
                aria-expanded={open}
                aria-controls={open ? panelId : undefined}
                onClick={() => setOpen(!open)}
                className="flex min-h-12 w-full items-center gap-2 rounded-md px-2 text-left group-data-narrow/menu:justify-center hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
            >
                <UserInfo user={user} />
                <ChevronUp
                    aria-hidden
                    className="ml-auto size-4 shrink-0 group-data-narrow/menu:hidden"
                />
            </button>
        </div>
    );
}
