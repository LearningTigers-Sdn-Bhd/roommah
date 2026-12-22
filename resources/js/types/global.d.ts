import type { User } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: { user: User | null };
            sidebarOpen: boolean;
            homePortal: {
                kind: 'admin' | 'company' | 'owner' | 'partner' | 'staff';
                partnerName: string | null;
            } | null;
            adminRequiresTwoFactor?: boolean | null;
            adminTwoFactorReminder?: boolean;
            currentProperty: App.Data.Property.CurrentPropertyData | null;
            accessibleProperties: App.Data.Property.PropertySummaryData[];
            accessibleGroups: { id: number; name: string }[];
            propertyPermissions: App.Data.Staff.PropertyPermissionsData | null;
            unreadNotificationsCount: number | null;
            waitingChatsCount: number;
            businessDate: string | null;
            propertyTimeZone: string | null;
            propertyCurrency: string | null;
            currencyDecimals: number | null;
            reportMenu: Record<string, Record<string, string>>;
            propertyFeatures: {
                facilities: boolean;
                transportation: boolean;
                boat: boolean;
                road: boolean;
                eInvoicing: boolean;
                meals: boolean;
                packages: boolean;
                aiAssistant: boolean;
                selfCheckIn: boolean;
                bookingWebsite: boolean;
                channels?: boolean;
                unitOwners: boolean;
                doorLocks: boolean;
                payouts: boolean;
            } | null;
            supportAccess?: {
                reason?: string;
                startedAt?: string;
            } | null;
            [key: string]: unknown;
        };
    }
}
