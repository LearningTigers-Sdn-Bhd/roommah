import {
    Banknote,
    BedDouble,
    BookOpenText,
    ChartColumn,
    Bus,
    Ship,
    Utensils,
    CalendarRange,
    MapPin,
    Car,
    Clock,
    Building2,
    FileSpreadsheet,
    Landmark,
    Moon,
    Blocks,
    BookOpenCheck,
    CalendarDays,
    LayoutDashboard,
    Layers,
    MessageSquareText,
    Network,
    ReceiptText,
    Settings,
    SprayCan,
    Tags,
    UserCog,
    Users,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as chargeItems } from '@/routes/catalogues/charge-items';
import { index as channels } from '@/routes/channels';
import { index as taxes } from '@/routes/catalogues/taxes';
import { index as companies } from '@/routes/finance/city-ledger/companies';
import { index as eInvoices } from '@/routes/finance/e-invoices';
import { index as statements } from '@/routes/finance/owner-statements';
import { index as payouts } from '@/routes/finance/payouts';
import { index as calendarActivities } from '@/routes/activities';
import { index as setupFacilities } from '@/routes/settings/facilities';
import { index as events } from '@/routes/events';
import { index as transfers } from '@/routes/transfers';
import { index as boats } from '@/routes/boats';
import { index as transportRoutes } from '@/routes/settings/transportation/routes';
import { index as periods } from '@/routes/settings/meal-periods';
import { mealCounts, dailyReport, guestList, show } from '@/routes/reports';
import {
    dashboard as frontDesk,
    timeline,
    rooms as roomView,
} from '@/routes/front-desk';
import { index as groups } from '@/routes/group';
import { index as chats } from '@/routes/ai-assistant/inbox';
import { index as requests } from '@/routes/guest-requests';
import { index as guests } from '@/routes/guests';
import { index as housekeeping } from '@/routes/housekeeping';
import { dashboard as propertyDashboard } from '@/routes/property';
import {
    general as propertySettings,
    agentPayments,
    printing,
} from '@/routes/property/settings';
import { index as staff } from '@/routes/property/settings/staff';
import { index as reservations } from '@/routes/reservations';
import { index as blocks } from '@/routes/rooms/room-blocks';
import { index as types } from '@/routes/rooms/room-types';
import { index as rooms } from '@/routes/rooms/rooms';
import { calendar as rateCalendar } from '@/routes/rates';
import { index as ratePlans } from '@/routes/settings/rate-plans';
import { index as invoices } from '@/routes/finance/city-ledger/invoices';
import { aging } from '@/routes/finance/city-ledger';
import { index as costs } from '@/routes/finance/property-costs';
import { index as banks } from '@/routes/catalogues/bank-accounts';
import { edit as einvoiceSettings } from '@/routes/finance/e-invoices/settings';
import { index as discounts } from '@/routes/catalogues/discounts';
import { index as revenue } from '@/routes/catalogues/room-revenue';
import { index as payments } from '@/routes/catalogues/payment-methods';
import { index as transactions } from '@/routes/catalogues/transaction-codes';
import { index as activitySetup } from '@/routes/settings/activities';
import { index as owners } from '@/routes/settings/unit-owners';
import { index as emails } from '@/routes/settings/guest-emails';
import { general as registration } from '@/routes/property/settings/registration-card';
import { general as website } from '@/routes/settings/booking-website';
import { index as roles } from '@/routes/property/settings/roles';
import { index as locks } from '@/routes/property/settings/door-locks';
import { index as notifications } from '@/routes/property/settings/notifications';
import { index as webhooks } from '@/routes/settings/webhooks';
import type { NavItem } from '@/types/navigation';
import type { StaffSection } from './sections';

export type StaffItem = NavItem & {
    /** Which rail section lists this page. Unset when no property is open. */
    section?: StaffSection['key'];
    /** More paths that belong to this page. */
    activePaths?: string[];
    permission?: App.Enums.Staff.PermissionEnum;
    liveOnly?: boolean;
    /** Opens over the current page. `href` is for places that can only visit. */
    action?: 'night-audit';
    feature?:
        | 'facilities'
        | 'road'
        | 'boat'
        | 'transportation'
        | 'eInvoicing'
        | 'meals'
        | 'aiAssistant'
        | 'channels'
        | 'unitOwners'
        | 'bookingWebsite'
        | 'doorLocks'
        | 'payouts';
};
export function staffNav(
    code?: string,
    reports: Record<string, Record<string, string>> = {},
): StaffItem[] {
    if (!code)
        return [
            { title: 'Dashboard', icon: LayoutDashboard, href: dashboard() },
            { title: 'Property groups', icon: Layers, href: groups() },
        ];
    const items: StaffItem[] = [];
    function group(
        section: StaffSection['key'],
        group: string,
        pages: StaffItem[],
    ) {
        items.push(...pages.map((page) => ({ ...page, section, group })));
    }
    group('front-desk', 'Overview', [
        {
            title: 'Dashboard',
            icon: LayoutDashboard,
            href: propertyDashboard(code),
            activePaths: [frontDesk(code).url],
        },
        {
            title: 'Timeline view',
            icon: CalendarRange,
            href: timeline(code),
            permission: 'front-desk.view',
        },
        {
            title: 'Room view',
            icon: BedDouble,
            href: roomView(code),
            permission: 'front-desk.view',
        },
        {
            title: 'Activity calendar',

            feature: 'facilities',
            icon: MapPin,
            href: calendarActivities(code),
            permission: 'reservations.view',
        },
    ]);
    group('front-desk', 'Reservations', [
        {
            title: 'All reservations',
            icon: CalendarDays,
            href: reservations(code),
            permission: 'reservations.view',
        },
        {
            title: 'Events',

            feature: 'facilities',
            icon: CalendarRange,
            href: events(code),
            permission: 'events.view',
        },
        {
            title: 'Boat trips',

            feature: 'boat',
            icon: Ship,
            href: boats(code),
            permission: 'reservations.view',
        },
        {
            title: 'Transfers',

            feature: 'road',
            icon: Bus,
            href: transfers(code),
            permission: 'reservations.view',
        },
    ]);
    group('front-desk', 'Guest services', [
        {
            title: 'Guests',
            icon: Users,
            href: guests(code),
            permission: 'guests.view',
        },
        {
            title: 'Guest requests',
            icon: MessageSquareText,
            href: requests(code),
            permission: 'guest-requests.view',
        },
        {
            title: 'Guest chats',

            feature: 'aiAssistant',
            icon: MessageSquareText,
            href: chats(code),
            permission: 'front-desk.view',
        },
    ]);
    group('front-desk', 'Rooms', [
        {
            title: 'Room blocks',
            icon: Blocks,
            href: blocks(code),
            permission: 'rooms.block',
        },
        {
            title: 'Housekeeping',
            icon: SprayCan,
            href: housekeeping(code),
            permission: 'housekeeping.view',
        },
    ]);
    group('front-desk', 'Operations', [
        {
            title: 'Rate calendar',
            icon: CalendarDays,
            href: rateCalendar(code),
            permission: 'rates.view',
        },
        {
            title: 'Night audit',
            icon: Moon,
            href: propertyDashboard(code, { query: { 'night-audit': 1 } }),
            action: 'night-audit',
            permission: 'night-audit.run',
            liveOnly: true,
        },
    ]);
    group('products', 'Rooms', [
        {
            title: 'Room types',
            icon: BookOpenCheck,
            href: types(code),
            permission: 'rooms.view',
        },
        {
            title: 'Rooms',
            icon: BedDouble,
            href: rooms(code),
            permission: 'rooms.view',
        },
    ]);
    group('products', 'Rates', [
        {
            title: 'Rate plans',
            icon: Tags,
            href: ratePlans(code),
            permission: 'settings.manage',
        },
        {
            title: 'Room revenue',
            icon: Banknote,
            href: revenue(code),
            permission: 'settings.manage',
        },
        {
            title: 'Discounts',
            icon: Tags,
            href: discounts(code),
            permission: 'settings.manage',
        },
    ]);
    group('products', 'Extras', [
        {
            title: 'Charge items',
            icon: ReceiptText,
            href: chargeItems(code),
            permission: 'settings.manage',
        },
        {
            title: 'Facilities',

            feature: 'facilities',
            icon: Building2,
            href: setupFacilities(code),
            permission: 'settings.manage',
        },
        {
            title: 'Activities',
            icon: MapPin,
            href: activitySetup(code),
            permission: 'settings.manage',
            feature: 'facilities',
        },
        {
            title: 'Transportation',

            feature: 'transportation',
            icon: Car,
            href: transportRoutes(code),
            permission: 'settings.manage',
            activePaths: [transportRoutes(code).url.replace(/\/routes$/, '')],
        },
        {
            title: 'Meal periods',

            feature: 'meals',
            icon: Clock,
            href: periods(code),
            permission: 'settings.manage',
        },
    ]);
    group('products', 'Billing', [
        {
            title: 'Taxes',
            icon: ReceiptText,
            href: taxes(code),
            permission: 'settings.manage',
        },
        {
            title: 'Payment methods',
            icon: Banknote,
            href: payments(code),
            permission: 'settings.manage',
        },
        {
            title: 'Transaction codes',
            icon: ReceiptText,
            href: transactions(code),
            permission: 'settings.manage',
        },
    ]);
    group('finance', 'City ledger', [
        {
            title: 'Companies',
            activePaths: [`/p/${code}/finance/city-ledger`],
            icon: BookOpenText,
            href: companies(code),
            permission: 'company.view',
        },
        {
            title: 'Invoices',
            icon: ReceiptText,
            href: invoices(code),
            permission: 'company.view',
        },
        {
            title: 'Aging',
            icon: Clock,
            href: aging(code),
            permission: 'company.view',
        },
    ]);
    group('finance', 'E-invoicing', [
        {
            title: 'E-invoices',
            icon: FileSpreadsheet,
            href: eInvoices(code),
            feature: 'eInvoicing',
            permission: 'einvoice.view',
        },
    ]);
    group('finance', 'Unit owners', [
        {
            title: 'Owner statements',
            icon: Landmark,
            href: statements(code),
            permission: 'owner_statements.view',
            feature: 'unitOwners',
            liveOnly: true,
        },
        {
            title: 'Property costs',
            icon: Banknote,
            href: costs(code),
            permission: 'owner_statements.view',
            feature: 'unitOwners',
            liveOnly: true,
        },
    ]);
    group('finance', 'Roommah', [
        {
            title: 'Payouts',
            icon: Banknote,
            href: payouts(code),
            permission: 'payouts.view',
            feature: 'payouts',
        },
    ]);
    group('finance', 'Setup', [
        {
            title: 'Bank accounts',
            icon: Landmark,
            href: banks(code),
            permission: 'settings.manage',
        },
        {
            title: 'Agent payments',
            icon: Banknote,
            href: agentPayments(code),
            permission: 'settings.manage',
        },
        {
            title: 'E-invoice settings',
            icon: Settings,
            href: einvoiceSettings(code),
            permission: 'einvoice.view',
            feature: 'eInvoicing',
        },
    ]);
    group('reports', 'Operations', [
        {
            title: 'Daily report',
            icon: ChartColumn,
            href: dailyReport(code),
            permission: 'reports.view',
            activePaths: [dailyReport(code).url.replace(/\/daily-report$/, '')],
        },
        {
            title: 'Guest list',
            icon: Users,
            href: guestList(code),
            permission: 'reports.view',
        },
        {
            title: 'Meal counts',

            feature: 'meals',
            icon: Utensils,
            href: mealCounts(code),
            permission: 'reports.view',
        },
    ]);
    for (const [category, entries] of Object.entries(reports)) {
        const pages: StaffItem[] = [];
        for (const [report, title] of Object.entries(entries)) {
            const page: StaffItem = {
                title,
                icon: ChartColumn,
                href: show({ property: code, report }),
                permission: 'reports.view',
            };
            if (report === 'house-status') {
                group('front-desk', 'Rooms', [page]);
            } else {
                pages.push(page);
            }
        }
        group('reports', category, pages);
    }
    group('settings', 'Property', [
        {
            title: 'Details',

            activePaths: [`/p/${code}/settings`],
            icon: Settings,
            href: propertySettings(code),
            permission: 'settings.manage',
        },
        {
            title: 'Unit owners',
            icon: Users,
            href: owners(code),
            permission: 'settings.manage',
            feature: 'unitOwners',
            liveOnly: true,
        },
    ]);
    group('settings', 'Guest experience', [
        {
            title: 'Guest emails',
            icon: MessageSquareText,
            href: emails(code),
            permission: 'settings.manage',
        },
    ]);
    group('settings', 'Documents', [
        {
            title: 'Print configuration',
            icon: Settings,
            href: printing(code),
            permission: 'settings.manage',
        },
        {
            title: 'Registration card',
            icon: BookOpenText,
            href: registration(code),
            permission: 'settings.manage',
        },
    ]);
    group('settings', 'Distribution', [
        {
            title: 'Booking website',
            icon: LayoutDashboard,
            href: website(code),
            permission: 'booking-website.manage',
            feature: 'bookingWebsite',
        },
        {
            title: 'Channels',
            icon: Network,
            href: channels(code),
            permission: 'channel.view',
            liveOnly: true,
            feature: 'channels',
        },
    ]);
    group('settings', 'Team', [
        {
            title: 'Staff',
            icon: UserCog,
            href: staff(code),
            permission: 'staff.view',
        },
        {
            title: 'Roles',
            icon: UserCog,
            href: roles(code),
            permission: 'roles.manage',
        },
    ]);
    group('settings', 'Integrations', [
        {
            title: 'Door locks',
            icon: BedDouble,
            href: locks(code),
            permission: 'settings.manage',
            feature: 'doorLocks',
        },
        {
            title: 'Webhooks',
            icon: Network,
            href: webhooks(code),
            permission: 'settings.manage',
        },
    ]);
    group('settings', 'System', [
        {
            title: 'Notifications',
            icon: MessageSquareText,
            href: notifications(code),
            permission: 'settings.manage',
        },
    ]);
    return items;
}
