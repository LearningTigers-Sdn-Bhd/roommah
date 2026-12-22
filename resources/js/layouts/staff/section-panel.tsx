import { Link } from '@inertiajs/react';
import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { openNightAudit } from '@/features/night-audit/open-night-audit';
import type { StaffItem } from './nav';

/** The pages of one section, in titled groups that fold. */
export function SectionPanel({
    items,
    current,
}: {
    items: StaffItem[];
    current?: StaffItem;
}) {
    const { setOpenMobile } = useSidebar();
    const [folded, setFolded] = useState<string[]>([]);

    return Object.entries(
        Object.groupBy(items, (item) => item.group ?? ''),
    ).map(([group, pages = []]) => {
        const open = !folded.includes(group);
        const Toggle = open ? Minus : Plus;
        return (
            <Collapsible
                key={group}
                open={open}
                onOpenChange={(next) =>
                    setFolded((list) =>
                        next
                            ? list.filter((name) => name !== group)
                            : [...list, group],
                    )
                }
                asChild
            >
                <SidebarGroup className="px-2 after:absolute after:inset-x-3 after:bottom-0 after:h-px after:bg-sidebar-border last:after:hidden">
                    <SidebarGroupLabel
                        asChild
                        className="text-xs font-semibold tracking-wide uppercase max-md:h-11"
                    >
                        <CollapsibleTrigger className="w-full gap-2 before:h-3 before:w-1 before:shrink-0 before:rounded-full before:bg-sidebar-primary">
                            {group}
                            <Toggle aria-hidden className="ml-auto" />
                        </CollapsibleTrigger>
                    </SidebarGroupLabel>
                    <CollapsibleContent>
                        <SidebarMenu>
                            {pages.map((item) => (
                                <SidebarMenuItem key={item.title}>
                                    {item.action === 'night-audit' ? (
                                        <SidebarMenuButton
                                            className="max-md:h-11"
                                            onClick={() => {
                                                setOpenMobile(false);
                                                openNightAudit();
                                            }}
                                        >
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </SidebarMenuButton>
                                    ) : (
                                        <SidebarMenuButton
                                            asChild
                                            isActive={item === current}
                                            className="max-md:h-11"
                                        >
                                            <Link
                                                href={item.href}
                                                aria-current={
                                                    item === current
                                                        ? 'page'
                                                        : undefined
                                                }
                                                onClick={() =>
                                                    setOpenMobile(false)
                                                }
                                            >
                                                {item.icon && <item.icon />}
                                                <span>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    )}
                                    {!!item.badge && (
                                        <SidebarMenuBadge className="rounded-full bg-sidebar-primary text-sidebar-primary-foreground!">
                                            {item.badge > 99
                                                ? '99+'
                                                : item.badge}
                                            <span className="sr-only">
                                                {' '}
                                                waiting
                                            </span>
                                        </SidebarMenuBadge>
                                    )}
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    </CollapsibleContent>
                </SidebarGroup>
            </Collapsible>
        );
    });
}
