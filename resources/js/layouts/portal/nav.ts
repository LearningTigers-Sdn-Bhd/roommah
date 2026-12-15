import {
    Building2,
    CalendarDays,
    FileText,
    LayoutDashboard,
    Hotel,
} from 'lucide-react';
import { dashboard, properties, property, statements } from '@/routes/portal';
import { index as bookings } from '@/routes/portal/bookings';
import type { NavItem } from '@/types/navigation';
export function portalNav(code?: string): NavItem[] {
    const items: NavItem[] = [
        { title: 'Dashboard', href: dashboard(), icon: LayoutDashboard },
        { title: 'Properties', href: properties(), icon: Building2 },
    ];
    if (code)
        items.push(
            { title: 'Overview', href: property(code), icon: Hotel },
            { title: 'Bookings', href: bookings(code), icon: CalendarDays },
            { title: 'Statements', href: statements(code), icon: FileText },
        );
    return items;
}
