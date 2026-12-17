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
    ConciergeBell,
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
import { panel } from '@/routes/night-audit';
import { index as calendarActivities } from '@/routes/activities';
import { index as setupFacilities } from '@/routes/settings/facilities';
import { index as events } from '@/routes/events';
import { index as transfers } from '@/routes/transfers';
import { index as boats } from '@/routes/boats';
import { index as transportRoutes } from '@/routes/settings/transportation/routes';
import { index as periods } from '@/routes/settings/meal-periods';
import { mealCounts, dailyReport } from '@/routes/reports';
import { dashboard as frontDesk } from '@/routes/front-desk';
import { index as groups } from '@/routes/group';
import { index as chats } from '@/routes/ai-assistant/inbox';
import { index as requests } from '@/routes/guest-requests';
import { index as guests } from '@/routes/guests';
import { index as housekeeping } from '@/routes/housekeeping';
import { dashboard as propertyDashboard } from '@/routes/property';
import { general as propertySettings } from '@/routes/property/settings';
import { index as staff } from '@/routes/property/settings/staff';
import { index as reservations } from '@/routes/reservations';
import { index as blocks } from '@/routes/rooms/room-blocks';
import { index as types } from '@/routes/rooms/room-types';
import { index as rooms } from '@/routes/rooms/rooms';
import { calendar as rateCalendar } from '@/routes/rates';
import { index as ratePlans } from '@/routes/settings/rate-plans';
import type { NavItem } from '@/types/navigation';
import type { StaffSection } from './sections';

export type StaffItem = NavItem & {
    /** Which rail section lists this page. Unset when no property is open. */
    section?: StaffSection['key'];
    /** More paths that belong to this page. */
    activePaths?: string[];
    permission?: App.Enums.Staff.PermissionEnum;
    liveOnly?: boolean;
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
        | 'payouts';
};
export function staffNav(code?: string): StaffItem[] {
    if (!code)
        return [
            { title: 'Dashboard', icon: LayoutDashboard, href: dashboard() },
            { title: 'Property groups', icon: Layers, href: groups() },
        ];
    const items: StaffItem[] = [
        {
            title: 'Dashboard',
            section: 'front-desk',
            group: 'Overview',
            icon: LayoutDashboard,
            href: propertyDashboard(code),
        },
        {
            title: 'Front desk',
            section: 'front-desk',
            group: 'Overview',
            icon: ConciergeBell,
            href: frontDesk(code),
            permission: 'front-desk.view',
        },
        {
            title: 'Reservations',
            section: 'front-desk',
            group: 'Overview',
            icon: CalendarDays,
            href: reservations(code),
            permission: 'reservations.view',
        },
        {
            title: 'Night audit',
            section: 'front-desk',
            group: 'Overview',
            icon: Moon,
            href: panel(code),
            permission: 'night-audit.run',
            liveOnly: true,
        },
        {
            title: 'Guests',
            section: 'front-desk',
            group: 'Guest services',
            icon: Users,
            href: guests(code),
            permission: 'guests.view',
        },
        {
            title: 'Guest chats',
            section: 'front-desk',
            group: 'Guest services',
            feature: 'aiAssistant',
            icon: MessageSquareText,
            href: chats(code),
            permission: 'front-desk.view',
        },
        {
            title: 'Guest requests',
            section: 'front-desk',
            group: 'Guest services',
            icon: MessageSquareText,
            href: requests(code),
            permission: 'guest-requests.view',
        },
        {
            title: 'Rate calendar',
            section: 'rooms',
            group: 'Daily work',
            icon: CalendarDays,
            href: rateCalendar(code),
            permission: 'rates.view',
        },
        {
            title: 'Housekeeping',
            section: 'rooms',
            group: 'Daily work',
            icon: SprayCan,
            href: housekeeping(code),
            permission: 'housekeeping.view',
        },
        {
            title: 'Rooms',
            section: 'rooms',
            group: 'Inventory',
            icon: BedDouble,
            href: rooms(code),
            permission: 'rooms.view',
        },
        {
            title: 'Room types',
            section: 'rooms',
            group: 'Inventory',
            icon: BookOpenCheck,
            href: types(code),
            permission: 'rooms.view',
        },
        {
            title: 'Room blocks',
            section: 'rooms',
            group: 'Inventory',
            icon: Blocks,
            href: blocks(code),
            permission: 'rooms.block',
        },
        {
            title: 'Transfers',
            section: 'services',
            group: 'Operations',
            feature: 'road',
            icon: Bus,
            href: transfers(code),
            permission: 'reservations.view',
        },
        {
            title: 'Boats',
            section: 'services',
            group: 'Operations',
            feature: 'boat',
            icon: Ship,
            href: boats(code),
            permission: 'reservations.view',
        },
        {
            title: 'Activities',
            section: 'services',
            group: 'Operations',
            feature: 'facilities',
            icon: MapPin,
            href: calendarActivities(code),
            permission: 'reservations.view',
        },
        {
            title: 'Events',
            section: 'services',
            group: 'Operations',
            feature: 'facilities',
            icon: CalendarRange,
            href: events(code),
            permission: 'events.view',
        },
        {
            title: 'Meal counts',
            section: 'services',
            group: 'Operations',
            feature: 'meals',
            icon: Utensils,
            href: mealCounts(code),
            permission: 'reports.view',
        },
        {
            title: 'City ledger',
            activePaths: [`/p/${code}/finance/city-ledger`],
            section: 'finance',
            group: 'Money',
            icon: BookOpenText,
            href: companies(code),
            permission: 'company.view',
        },
        {
            title: 'E-invoices',
            section: 'finance',
            group: 'Money',
            icon: FileSpreadsheet,
            href: eInvoices(code),
            feature: 'eInvoicing',
            permission: 'einvoice.view',
        },
        {
            title: 'Owner statements',
            section: 'finance',
            group: 'Money',
            icon: Landmark,
            href: statements(code),
            permission: 'owner_statements.view',
            feature: 'unitOwners',
            liveOnly: true,
        },
        {
            title: 'Payouts',
            section: 'finance',
            group: 'Money',
            icon: Banknote,
            href: payouts(code),
            permission: 'payouts.view',
            feature: 'payouts',
        },
        {
            title: 'Reports',
            section: 'reports',
            group: 'Reports',
            icon: ChartColumn,
            href: dailyReport(code),
            permission: 'reports.view',
        },
        {
            title: 'Property settings',
            section: 'settings',
            group: 'Property',
            activePaths: [`/p/${code}/settings`],
            icon: Settings,
            href: propertySettings(code),
            permission: 'settings.manage',
        },
        {
            title: 'Staff',
            section: 'settings',
            group: 'Property',
            icon: UserCog,
            href: staff(code),
            permission: 'staff.view',
        },
        {
            title: 'Channels',
            section: 'settings',
            group: 'Property',
            icon: Network,
            href: channels(code),
            permission: 'channel.view',
            liveOnly: true,
            feature: 'channels',
        },
        {
            title: 'Rate plans',
            section: 'settings',
            group: 'Rates and charges',
            icon: Tags,
            href: ratePlans(code),
            permission: 'settings.manage',
        },
        {
            title: 'Catalogues',
            section: 'settings',
            group: 'Rates and charges',
            activePaths: [
                'discounts',
                'payment-methods',
                'bank-accounts',
                'transaction-codes',
                'room-revenue',
            ].map((page) => `/p/${code}/settings/${page}`),
            icon: ReceiptText,
            href: chargeItems(code),
            permission: 'settings.manage',
        },
        {
            title: 'Taxes',
            section: 'settings',
            group: 'Rates and charges',
            icon: ReceiptText,
            href: taxes(code),
            permission: 'settings.manage',
        },
        {
            title: 'Facility setup',
            section: 'settings',
            group: 'Facilities and transport',
            feature: 'facilities',
            icon: Building2,
            href: setupFacilities(code),
            permission: 'settings.manage',
        },
        {
            title: 'Transport setup',
            section: 'settings',
            group: 'Facilities and transport',
            feature: 'transportation',
            icon: Car,
            href: transportRoutes(code),
            permission: 'settings.manage',
        },
        {
            title: 'Meal periods',
            section: 'settings',
            group: 'Facilities and transport',
            feature: 'meals',
            icon: Clock,
            href: periods(code),
            permission: 'settings.manage',
        },
    ];
    return items;
}
