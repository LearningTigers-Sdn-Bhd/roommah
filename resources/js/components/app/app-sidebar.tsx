import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app/app-logo';
import { NavMain } from '@/components/app/nav-main';
import { NavUser } from '@/components/app/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types/navigation';

export function AppSidebar({
    items,
    portal,
    guest,
}: {
    items: NavItem[];
    portal: string;
    guest: boolean;
}) {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild size="lg">
                            <Link href={items[0].href}>
                                <AppLogo portal={portal} />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent className="group-data-[collapsible=icon]:overflow-x-hidden group-data-[collapsible=icon]:overflow-y-auto">
                <nav aria-label={portal}>
                    <NavMain items={items} />
                </nav>
            </SidebarContent>
            {!guest && (
                <SidebarFooter className="before:border-t before:border-sidebar-border">
                    <NavUser />
                </SidebarFooter>
            )}
        </Sidebar>
    );
}
