import {
    BedDouble,
    CalendarDays,
    ConciergeBell,
    LayoutDashboard,
    ReceiptText,
    SprayCan,
    Users,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as taxes } from '@/routes/catalogues/taxes';
import { dashboard as frontDesk } from '@/routes/front-desk';
import { index as guests } from '@/routes/guests';
import { index as housekeeping } from '@/routes/housekeeping';
import { dashboard as propertyDashboard } from '@/routes/property';
import { index as reservations } from '@/routes/reservations';
import { index as rooms } from '@/routes/rooms/rooms';
import type { NavItem } from '@/types/navigation';

type StaffItem = NavItem & { permission?: App.Enums.Staff.PermissionEnum };
export function staffNav(code?: string): StaffItem[] {
    if (!code)
        return [
            { title: 'Dashboard', icon: LayoutDashboard, href: dashboard() },
        ];
    return [
        {
            title: 'Dashboard',
            icon: LayoutDashboard,
            href: propertyDashboard(code),
        },
        {
            title: 'Front desk',
            icon: ConciergeBell,
            href: frontDesk(code),
            permission: 'front-desk.view',
        },
        {
            title: 'Reservations',
            icon: CalendarDays,
            href: reservations(code),
            permission: 'reservations.view',
        },
        {
            title: 'Rooms',
            icon: BedDouble,
            href: rooms(code),
            permission: 'rooms.view',
        },
        {
            title: 'Guests',
            icon: Users,
            href: guests(code),
            permission: 'guests.view',
        },
        {
            title: 'Housekeeping',
            icon: SprayCan,
            href: housekeeping(code),
            permission: 'housekeeping.view',
        },
        {
            title: 'Taxes',
            icon: ReceiptText,
            href: taxes(code),
            permission: 'settings.manage',
        },
    ];
}
