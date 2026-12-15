import { usePage } from '@inertiajs/react';
import { AppShell } from '@/components/app/app-shell';
import { portalNav } from '@/layouts/portal/nav';
import type { AppLayoutProps } from '@/types/ui';
export default function PortalLayout(layout: AppLayoutProps) {
    const { props } = usePage();
    return (
        <AppShell
            {...layout}
            portal="Company portal"
            items={portalNav(props.currentProperty?.code)}
        />
    );
}
