import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types/navigation';

export function NavMain({ items }: { items: NavItem[] }) {
    const { isCurrentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();
    const isCurrent = (item: NavItem) =>
        isCurrentUrl(item.href, undefined, item.matchChildren);

    return (
        <>
            {Object.entries(
                Object.groupBy(items, (item) => item.group ?? ''),
            ).map(([group, links]) => (
                <SidebarGroup
                    key={group}
                    className="px-2 py-0 not-first:before:my-2 not-first:before:border-t not-first:before:border-sidebar-border md:[@media(max-height:800px)]:not-first:before:my-1.5"
                >
                    {group && (
                        <SidebarGroupLabel className="gap-2 text-[13px] font-semibold before:h-3 before:w-1 before:rounded-full before:bg-sidebar-primary md:[@media(max-height:800px)]:h-6.5 md:[@media(max-height:800px)]:group-data-[collapsible=icon]:-mt-6.5">
                            {group}
                        </SidebarGroupLabel>
                    )}
                    <SidebarMenu className="md:[@media(max-height:800px)]:gap-0.5">
                        {links?.map((item) => (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    className="max-md:h-11 md:[@media(max-height:800px)]:h-7.5"
                                    isActive={isCurrent(item)}
                                    tooltip={{ children: item.title }}
                                >
                                    {item.external ? (
                                        <a
                                            href={toUrl(item.href)}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </a>
                                    ) : (
                                        <Link
                                            href={item.href}
                                            aria-current={
                                                isCurrent(item)
                                                    ? 'page'
                                                    : undefined
                                            }
                                            onClick={() => setOpenMobile(false)}
                                        >
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </Link>
                                    )}
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </>
    );
}
