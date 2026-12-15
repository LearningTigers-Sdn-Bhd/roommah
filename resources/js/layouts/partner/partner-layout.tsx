import { usePage } from '@inertiajs/react';
import { AppShell } from '@/components/app/app-shell';
import { partnerNav } from '@/layouts/partner/nav';
import type { AppLayoutProps } from '@/types/ui';
export default function PartnerLayout(layout: AppLayoutProps) {
    const { props } = usePage<{ partner: { name: string } }>();
    return (
        <AppShell {...layout} portal={props.partner.name} items={partnerNav} />
    );
}
