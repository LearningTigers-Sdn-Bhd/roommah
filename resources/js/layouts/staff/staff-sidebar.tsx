import { router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { DateText } from '@/components/app/date-text';
import { Sidebar, useSidebar } from '@/components/ui/sidebar';
import { dashboard } from '@/routes/property';
import { currentItem } from './current-item';
import type { StaffItem } from './nav';
import { SectionPanel } from './section-panel';
import { SectionRail } from './section-rail';
import { staffSections, type StaffSection } from './sections';

/**
 * The property sidebar: a rail of sections and, beside it, the pages of one. The rail runs edge to
 * edge, so the inset padding on those sides is dropped.
 */
export function StaffSidebar({
    code,
    items,
    footer,
}: {
    code: string;
    items: StaffItem[];
    footer?: ReactNode;
}) {
    const {
        url,
        props: { businessDate },
    } = usePage();
    const path = url.split('?')[0];
    const { state, isMobile, setOpen } = useSidebar();
    const home = dashboard(code);
    const current = currentItem(items, path, home.url);
    // A picked section holds until the next page.
    const [picked, setPicked] = useState<{
        path: string;
        key: StaffSection['key'];
    }>();
    const shown =
        picked?.path === path
            ? picked.key
            : (current?.section ?? items[0]?.section);
    const sections = staffSections.filter((section) =>
        items.some((item) => item.section === section.key),
    );

    const pick = (key: StaffSection['key']) => {
        const pages = items.filter((item) => item.section === key);
        // A section with one page has nothing to choose: open it.
        if (pages.length === 1) router.visit(pages[0].href);
        else if (!isMobile) setOpen(true);
        setPicked({ path, key });
    };

    return (
        <Sidebar collapsible="icon" variant="inset" className="py-0! pl-0!">
            <nav aria-label="Property" className="flex h-full min-h-0">
                <SectionRail
                    home={home}
                    sections={sections}
                    shown={shown}
                    onPick={pick}
                />
                {(isMobile || state === 'expanded') && (
                    <div className="flex min-w-0 flex-1 flex-col dark:border-l dark:border-sidebar-border">
                        {/* Lines up with the page header beside it: 8px inset plus its height. */}
                        <div className="relative mt-2 grid h-14 shrink-0 content-center px-4 leading-tight after:absolute after:inset-x-3 after:bottom-0 after:h-px after:bg-sidebar-border">
                            <p className="truncate font-semibold">
                                {
                                    sections.find(
                                        (section) => section.key === shown,
                                    )?.title
                                }
                            </p>
                            {businessDate && (
                                <p className="truncate text-xs text-muted-foreground">
                                    Business date{' '}
                                    <DateText value={businessDate} />
                                </p>
                            )}
                        </div>
                        <div className="min-h-0 flex-1 overflow-y-auto">
                            <SectionPanel
                                items={items.filter(
                                    (item) => item.section === shown,
                                )}
                                current={current}
                            />
                        </div>
                        {footer && (
                            <div className="relative grid p-2 before:absolute before:inset-x-3 before:top-0 before:h-px before:bg-sidebar-border">
                                {footer}
                            </div>
                        )}
                    </div>
                )}
            </nav>
        </Sidebar>
    );
}
