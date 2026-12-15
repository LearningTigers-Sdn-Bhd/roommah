import { usePage } from '@inertiajs/react';
import { AppShell } from '@/components/app/app-shell';
import { ownerNav } from '@/layouts/owner/nav';
import type { AppLayoutProps } from '@/types/ui';
export default function OwnerLayout(layout: AppLayoutProps) {
    const { props } = usePage();
    return (
        <AppShell
            {...layout}
            portal="Unit owner"
            items={ownerNav(props.currentProperty?.code)}
        />
    );
}
