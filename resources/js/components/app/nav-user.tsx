import { usePage } from '@inertiajs/react';
import { ChevronsUpDown } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { UserInfo } from '@/components/app/user-info';
import { UserMenuContent } from '@/components/app/user-menu-content';
import { useIsMobile } from '@/hooks/use-mobile';

/** `compact` shows the avatar alone, for a narrow rail. */
export function NavUser({ compact = false }: { compact?: boolean }) {
    const { auth } = usePage().props;
    const { state } = useSidebar();
    const isMobile = useIsMobile();

    if (!auth.user) {
        return null;
    }

    const menu = (
        <DropdownMenuContent
            className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
            align="end"
            side={
                isMobile
                    ? 'bottom'
                    : compact
                      ? 'right'
                      : state === 'collapsed'
                        ? 'left'
                        : 'bottom'
            }
        >
            <UserMenuContent user={auth.user} />
        </DropdownMenuContent>
    );

    if (compact) {
        return (
            <DropdownMenu>
                <DropdownMenuTrigger
                    className="shrink-0 rounded-full focus-visible:ring-2 focus-visible:ring-sidebar-ring [&_[data-slot=avatar-fallback]]:bg-sidebar-primary-foreground/20 [&_[data-slot=avatar-fallback]]:text-current [&>div:last-child]:sr-only"
                    data-test="sidebar-menu-button"
                >
                    <UserInfo user={auth.user} />
                </DropdownMenuTrigger>
                {menu}
            </DropdownMenu>
        );
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            className="group text-sidebar-accent-foreground data-[state=open]:bg-sidebar-accent"
                            data-test="sidebar-menu-button"
                        >
                            <UserInfo user={auth.user} />
                            <ChevronsUpDown className="ml-auto size-4" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    {menu}
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
