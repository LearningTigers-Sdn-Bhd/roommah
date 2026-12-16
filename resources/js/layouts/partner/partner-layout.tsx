import { usePage } from '@inertiajs/react';
import { AppShell } from '@/components/app/app-shell';
import { partnerNav } from '@/layouts/partner/nav';
import type { AppLayoutProps } from '@/types/ui';
export default function PartnerLayout(layout: AppLayoutProps) {
    const { props } = usePage<{ partner?: { name: string } }>();
    // Account pages (settings, inbox) have no partner prop, so the name comes from the shared home portal.
    const name =
        props.partner?.name ?? props.homePortal?.partnerName ?? 'Partner';

    return <AppShell {...layout} portal={name} items={partnerNav} />;
}
