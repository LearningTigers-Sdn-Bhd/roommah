import { Link } from '@inertiajs/react';
import { Hotel } from 'lucide-react';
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
                                <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground">
                                    <Hotel className="size-5" />
                                </span>
                                <span className="grid min-w-0 text-left leading-tight">
                                    <span className="font-semibold">
                                        Roommah
                                    </span>
                                    <span className="truncate text-xs text-muted-foreground">
                                        {portal}
                                    </span>
                                </span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent>
                <nav aria-label={portal}>
                    <NavMain items={items} />
                </nav>
            </SidebarContent>
            {!guest && (
                <SidebarFooter>
                    <NavUser />
                </SidebarFooter>
            )}
        </Sidebar>
    );
}
