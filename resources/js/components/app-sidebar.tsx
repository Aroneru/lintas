import { Link, usePage } from '@inertiajs/react';
import { DoorOpen, History, House, Map, Users } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { t } from '@/lib/i18n';
import { changeLog, dashboard, map } from '@/routes';
import { index as rooms } from '@/routes/rooms';
import { index as users } from '@/routes/users';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { can } = usePage().props.auth;
    const items: NavItem[] = [
        { title: t('nav.dashboard'), href: dashboard(), icon: House },
        { title: t('nav.map'), href: map(), icon: Map },
        { title: t('nav.rooms'), href: rooms(), icon: DoorOpen },
    ];

    if (can.manageUsers) {
        items.push({ title: t('nav.users'), href: users(), icon: Users });
    }
    if (can.viewChangeLog) {
        items.push({ title: t('log.title'), href: changeLog(), icon: History });
    }

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
