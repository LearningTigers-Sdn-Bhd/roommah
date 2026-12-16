import { usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/admin/admin-layout';
import OwnerLayout from '@/layouts/owner/owner-layout';
import PartnerLayout from '@/layouts/partner/partner-layout';
import PortalLayout from '@/layouts/portal/portal-layout';
import StaffLayout from '@/layouts/staff/staff-layout';
import type { AppLayoutProps } from '@/types/ui';

/**
 * For pages every role shares (account settings, inbox, notifications): the person keeps their own portal's menu,
 * so an admin does not suddenly look like staff.
 */
export default function AccountLayout(layout: AppLayoutProps) {
    const kind = usePage().props.homePortal?.kind;

    switch (kind) {
        case 'admin':
            return <AdminLayout {...layout} />;
        case 'owner':
            return <OwnerLayout {...layout} />;
        case 'company':
            return <PortalLayout {...layout} />;
        case 'partner':
            return <PartnerLayout {...layout} />;
        default:
            return <StaffLayout {...layout} />;
    }
}
