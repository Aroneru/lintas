import { Link, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    DoorOpen,
    History,
    House,
    Map,
    Route,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { UserMenu } from '@/components/user-menu';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { t } from '@/lib/i18n';
import { changeLog, dashboard, map } from '@/routes';
import { index as rooms } from '@/routes/rooms';
import { index as schedules } from '@/routes/schedules';
import { index as travel } from '@/routes/travel';
import { index as users } from '@/routes/users';

type Item = {
    title: string;
    href: ReturnType<typeof dashboard>;
    icon: LucideIcon;
};

/**
 * Everything in the menu at the left. When the part around it has
 * `data-narrow`, names go below the icons instead of next to them, so nobody
 * has to guess what an icon means.
 */
export function AppMenu({ onChoose }: { onChoose?: () => void }) {
    const { can } = usePage().props.auth;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const items: Item[] = [
        { title: t('nav.dashboard'), href: dashboard(), icon: House },
        ...(can.manageSchedules
            ? [
                  {
                      title: t('schedules.title'),
                      href: schedules(),
                      icon: CalendarDays,
                  },
              ]
            : []),
        { title: t('nav.map'), href: map(), icon: Map },
        { title: t('travel.title'), href: travel(), icon: Route },
        { title: t('nav.rooms'), href: rooms(), icon: DoorOpen },
    ];

    if (can.manageUsers) {
        items.push({ title: t('nav.users'), href: users(), icon: Users });
    }
    if (can.viewChangeLog) {
        items.push({ title: t('log.title'), href: changeLog(), icon: History });
    }

    return (
        <nav
            aria-label={t('nav.main')}
            className="flex min-h-0 flex-1 flex-col gap-2 p-2"
        >
            <Link
                href={dashboard()}
                prefetch
                onClick={onChoose}
                className="flex min-h-12 items-center gap-2 self-start rounded-md px-2 group-data-narrow/menu:self-center group-data-narrow/menu:px-1"
            >
                <AppLogo nameClassName="group-data-narrow/menu:sr-only" />
            </Link>

            <ul className="min-h-0 flex-1 space-y-1 overflow-y-auto">
                {items.map(({ title, href, icon: Icon }) => (
                    <li key={title}>
                        <Link
                            href={href}
                            prefetch
                            onClick={onChoose}
                            aria-current={
                                isCurrentOrParentUrl(href) ? 'page' : undefined
                            }
                            className="flex min-h-9 items-center gap-2.5 rounded-md px-2.5 text-sm -outline-offset-2 group-data-narrow/menu:flex-col group-data-narrow/menu:gap-1 group-data-narrow/menu:px-0.5 group-data-narrow/menu:py-2 group-data-narrow/menu:text-center group-data-narrow/menu:text-xs hover:bg-sidebar-accent hover:text-sidebar-accent-foreground aria-[current=page]:bg-sidebar-accent aria-[current=page]:font-semibold aria-[current=page]:text-sidebar-accent-foreground pointer-coarse:min-h-11"
                        >
                            <Icon aria-hidden className="size-4 shrink-0" />
                            {title}
                        </Link>
                    </li>
                ))}
            </ul>

            <UserMenu onChoose={onChoose} />
        </nav>
    );
}
