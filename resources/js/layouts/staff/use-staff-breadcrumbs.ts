import { usePage } from '@inertiajs/react';
import { dashboard } from '@/routes/property';
import type { BreadcrumbItem } from '@/types/navigation';
import { toUrl } from '@/lib/utils';
import { currentItem } from './current-item';
import type { StaffItem } from './nav';
import { staffSections } from './sections';

const pathOf = (href: BreadcrumbItem['href']) => toUrl(href).split('?')[0];

/**
 * The rail section and the page's menu entry, then the page's own steps. A page below its menu
 * entry that names no steps gets one from its component.
 */
export function useStaffBreadcrumbs(
    items: StaffItem[],
    code?: string,
    own: BreadcrumbItem[] = [],
): BreadcrumbItem[] {
    const { url, component } = usePage();
    if (!code) return own;

    const home = dashboard(code);
    const path = url.split('?')[0];
    const item = currentItem(items, path, home.url);
    const section = staffSections.find(({ key }) => key === item?.section);
    if (!item || !section) return own;

    // A section has no page of its own, so its step opens its first page.
    const first = items.find((entry) => entry.section === section.key)!;
    const crumbs: BreadcrumbItem[] = [
        { title: section.title, href: first.href },
    ];
    // "Reports > Reports" says nothing twice.
    if (item.title !== section.title) {
        crumbs.push({ title: item.title, href: item.href });
    }
    // A step for the menu entry itself is already there.
    const steps = own.filter((step) => pathOf(step.href) !== pathOf(item.href));
    if (steps.length > 0) return [...crumbs, ...steps];

    if (
        own.length === 0 &&
        path !== pathOf(item.href) &&
        !(
            component === 'property/dashboard' &&
            item.activePaths?.includes(path)
        )
    ) {
        const name = component
            .split('/')
            .filter((part) => part !== 'index')
            .at(-1)!
            .replaceAll('-', ' ');
        crumbs.push({
            title:
                name === 'show'
                    ? 'Details'
                    : name.charAt(0).toUpperCase() + name.slice(1),
            href: url,
        });
    }
    return crumbs;
}
