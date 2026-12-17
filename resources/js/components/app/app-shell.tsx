import { usePage } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import { AppSearch } from '@/components/app/app-search';
import { AppSidebar } from '@/components/app/app-sidebar';
import { AppearanceMenu } from '@/components/app/appearance-menu';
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
    sidebar,
    end,
    searchItems = items,
    recordSearch,
    guest = false,
}: AppLayoutProps & {
    items: NavItem[];
    portal: string;
    header?: ReactNode;
    /** A portal's own sidebar. It then also owns the theme and account controls. */
    sidebar?: ReactNode;
    /** Sits after the search box, in place of the theme menu. Only with `sidebar`. */
    end?: ReactNode;
    searchItems?: NavItem[];
    recordSearch?: ComponentProps<typeof AppSearch>['recordSearch'];
    guest?: boolean;
}) {
    const {
        url,
        props: { auth, sidebarOpen },
    } = usePage();
    return (
        <SidebarProvider
            defaultOpen={sidebarOpen}
            className={
                sidebar
                    ? '[--sidebar-width-icon:4.5rem]! [--sidebar-width:19.5rem]!'
                    : 'md:[@media(max-height:800px)]:[--sidebar-width:14.5rem]!'
            }
        >
            {sidebar ?? (
                <AppSidebar items={items} portal={portal} guest={guest} />
            )}
            <SidebarInset className="min-w-0 overflow-x-clip">
                <header className="flex min-h-14 items-center gap-2 border-b px-3 py-1.5 sm:gap-4 sm:px-6">
                    <SidebarTrigger className="-ml-1 size-9" />
                    {breadcrumbs.length > 0 && (
                        <div className="hidden min-w-0 items-center gap-5 before:h-5 before:border-l md:flex [&>nav]:min-w-0">
                            <Breadcrumbs breadcrumbs={breadcrumbs} />
                        </div>
                    )}
                    <div className="ml-auto flex min-w-0 items-center gap-2 sm:gap-4">
                        {header}
                        {!guest && auth.user && (
                            <AppSearch
                                key={`${auth.user.id}:${url}:${Boolean(recordSearch)}`}
                                items={searchItems}
                                recordSearch={recordSearch}
                            />
                        )}
                        {sidebar ? end : <AppearanceMenu />}
                    </div>
                </header>
                <div className="min-w-0 flex-1 px-3 sm:px-5 print:px-0 [&>.mx-auto]:max-w-none [&>.mx-auto]:px-0">
                    {children}
                </div>
            </SidebarInset>
        </SidebarProvider>
    );
}
