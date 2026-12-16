import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { initializePalette } from '@/hooks/use-palette';
import AccountLayout from '@/layouts/account-layout';
import AdminLayout from '@/layouts/admin/admin-layout';
import GroupLayout from '@/layouts/group/group-layout';
import GuestLayout from '@/layouts/guest/guest-layout';
import OwnerLayout from '@/layouts/owner/owner-layout';
import PartnerLayout from '@/layouts/partner/partner-layout';
import PortalLayout from '@/layouts/portal/portal-layout';
import StaffLayout from '@/layouts/staff/staff-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Roommah';
const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

function resolvePage(name: string): Promise<ComponentType> {
    const exact = `./pages/${name}.tsx`;
    if (exact in pages) return pages[exact]().then((m) => m.default);
    const lower = exact.toLowerCase();
    const match = Object.keys(pages).find((key) => key.toLowerCase() === lower);
    if (match) return pages[match]().then((m) => m.default);
    throw new Error(`Page not found: ${exact}`);
}

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: resolvePage,
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
            case name.startsWith('portal/invitations/'):
            case name === 'owner/accept-invitation':
            case name === 'owner/invitation-unavailable':
                return AuthLayout;
            case name.startsWith('admin/'):
                return AdminLayout;
            case name.startsWith('owner/'):
                return OwnerLayout;
            case name.startsWith('portal/'):
                return PortalLayout;
            case name.startsWith('partner/'):
                return PartnerLayout;
            case name.startsWith('group/'):
                return GroupLayout;
            case name.startsWith('guest/'):
            case name.startsWith('self-check-in/'):
                return GuestLayout;
            case [
                'settings/profile',
                'settings/security',
                'settings/appearance',
            ].includes(name):
                return [AccountLayout, SettingsLayout];
            case name.startsWith('account/'):
            case name.startsWith('support/'):
                return AccountLayout;
            default:
                return StaffLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
initializePalette();
