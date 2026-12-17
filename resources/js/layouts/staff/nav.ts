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

type StaffItem = NavItem & {
    permission?: App.Enums.Staff.PermissionEnum;
    support?: boolean;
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
export function staffNav(code?: string, support = false): StaffItem[] {
    if (!code)
        return [
            { title: 'Dashboard', icon: LayoutDashboard, href: dashboard() },
            { title: 'Property groups', icon: Layers, href: groups() },
        ];
    const items: StaffItem[] = [
        {
            title: 'Dashboard',
            support: true,
            icon: LayoutDashboard,
            href: propertyDashboard(code),
        },
        {
            title: 'Front desk',
            group: 'Reception',
            icon: ConciergeBell,
            href: frontDesk(code),
            permission: 'front-desk.view',
        },
        {
            title: 'Reservations',
            group: 'Reception',
            support: true,
            icon: CalendarDays,
            href: reservations(code),
            permission: 'reservations.view',
        },
        {
            title: 'Rooms',
            group: 'Inventory',
            support: true,
            icon: BedDouble,
            href: rooms(code),
            permission: 'rooms.view',
        },
        {
            title: 'Room types',
            group: 'Inventory',
            icon: BookOpenCheck,
            href: types(code),
            permission: 'rooms.view',
            support: true,
        },
        {
            title: 'Room blocks',
            group: 'Inventory',
            icon: Blocks,
            href: blocks(code),
            permission: 'rooms.block',
        },
        {
            title: 'Rate calendar',
            group: 'Inventory',
            icon: CalendarDays,
            href: rateCalendar(code),
            permission: 'rates.view',
        },
        {
            title: 'Guests',
            group: 'Reception',
            icon: Users,
            href: guests(code),
            permission: 'guests.view',
        },
        {
            title: 'Housekeeping',
            group: 'Operations',
            icon: SprayCan,
            href: housekeeping(code),
            permission: 'housekeeping.view',
        },
        {
            title: 'Guest chats',
            feature: 'aiAssistant',
            group: 'Operations',
            icon: MessageSquareText,
            href: chats(code),
            permission: 'front-desk.view',
        },
        {
            title: 'Guest requests',
            group: 'Operations',
            icon: MessageSquareText,
            href: requests(code),
            permission: 'guest-requests.view',
        },
        {
            title: 'Night audit',
            group: 'Operations',
            icon: Moon,
            href: panel(code),
            permission: 'night-audit.run',
            liveOnly: true,
        },
        {
            title: 'Meal counts',
            feature: 'meals',
            group: 'Operations',
            icon: Utensils,
            href: mealCounts(code),
            permission: 'reports.view',
        },
        {
            title: 'Activities',
            feature: 'facilities',
            group: 'Operations',
            icon: MapPin,
            href: calendarActivities(code),
            permission: 'reservations.view',
        },
        {
            title: 'Facility setup',
            feature: 'facilities',
            group: 'Back office',
            icon: Building2,
            href: setupFacilities(code),
            permission: 'settings.manage',
        },
        {
            title: 'Events',
            feature: 'facilities',
            group: 'Operations',
            icon: CalendarRange,
            href: events(code),
            permission: 'events.view',
        },
        {
            title: 'Transfers',
            feature: 'road',
            group: 'Operations',
            icon: Bus,
            href: transfers(code),
            permission: 'reservations.view',
        },
        {
            title: 'Boats',
            feature: 'boat',
            group: 'Operations',
            icon: Ship,
            href: boats(code),
            permission: 'reservations.view',
        },
        {
            title: 'Transport setup',
            feature: 'transportation',
            group: 'Back office',
            icon: Car,
            href: transportRoutes(code),
            permission: 'settings.manage',
        },
        {
            title: 'Meal periods',
            feature: 'meals',
            group: 'Back office',
            icon: Clock,
            href: periods(code),
            permission: 'settings.manage',
        },
        {
            title: 'Reports',
            group: 'Back office',
            icon: ChartColumn,
            href: dailyReport(code),
            permission: 'reports.view',
        },
        {
            title: 'City ledger',
            group: 'Back office',
            icon: BookOpenText,
            href: companies(code),
            permission: 'company.view',
        },
        {
            title: 'E-invoices',
            group: 'Back office',
            icon: FileSpreadsheet,
            href: eInvoices(code),
            feature: 'eInvoicing',
            permission: 'einvoice.view',
        },
        {
            title: 'Owner statements',
            group: 'Back office',
            icon: Landmark,
            href: statements(code),
            permission: 'owner_statements.view',
            feature: 'unitOwners',
            liveOnly: true,
        },
        {
            title: 'Payouts',
            group: 'Back office',
            icon: Banknote,
            href: payouts(code),
            permission: 'payouts.view',
            feature: 'payouts',
        },
        {
            title: 'Rate plans',
            group: 'Setup',
            support: true,
            icon: Tags,
            href: ratePlans(code),
            permission: 'settings.manage',
        },
        {
            title: 'Catalogues',
            group: 'Setup',
            support: true,
            icon: ReceiptText,
            href: chargeItems(code),
            permission: 'settings.manage',
        },
        {
            title: 'Taxes',
            group: 'Setup',
            support: true,
            icon: ReceiptText,
            href: taxes(code),
            permission: 'settings.manage',
        },
        {
            title: 'Property settings',
            group: 'Setup',
            support: true,
            icon: Settings,
            href: propertySettings(code),
            permission: 'settings.manage',
        },
        {
            title: 'Channels',
            group: 'Setup',
            icon: Network,
            href: channels(code),
            permission: 'channel.view',
            liveOnly: true,
            feature: 'channels',
        },
        {
            title: 'Staff',
            group: 'Setup',
            icon: UserCog,
            href: staff(code),
            permission: 'staff.view',
        },
    ];
    return support ? items.filter((item) => item.support) : items;
}
