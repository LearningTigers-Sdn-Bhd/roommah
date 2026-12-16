import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { AppSidebar } from '@/components/app/app-sidebar';
import { Breadcrumbs } from '@/components/app/breadcrumbs';
import {
    SidebarProvider,
    SidebarInset,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types/navigation';
import type { AppLayoutProps } from '@/types/ui';

export function AppShell({
    children,
    breadcrumbs = [],
    items,
    portal,
    header,
    guest = false,
}: AppLayoutProps & {
    items: NavItem[];
    portal: string;
    header?: ReactNode;
    guest?: boolean;
}) {
    const { sidebarOpen } = usePage().props;
    return (
        <SidebarProvider
            defaultOpen={sidebarOpen}
            className="md:[@media(max-height:800px)]:[--sidebar-width:14.5rem]!"
        >
            <AppSidebar items={items} portal={portal} guest={guest} />
            <SidebarInset className="min-w-0 overflow-x-clip">
                <header className="flex min-h-16 items-center gap-3 border-b px-4 sm:px-6">
                    <SidebarTrigger className="-ml-1" />
                    <div className="hidden md:block">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                    {header}
                </header>
                {children}
            </SidebarInset>
        </SidebarProvider>
    );
}
