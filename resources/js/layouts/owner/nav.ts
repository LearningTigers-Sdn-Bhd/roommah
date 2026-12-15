import {
    Building2,
    CalendarDays,
    ChartNoAxesCombined,
    BookOpen,
    FileText,
    Home,
} from 'lucide-react';
import {
    index,
    show,
    bookings,
    calendar,
    statements,
    forecast,
} from '@/routes/owner';
import type { NavItem } from '@/types/navigation';
export function ownerNav(code?: string): NavItem[] {
    const home = { title: 'Properties', href: index(), icon: Building2 };
    if (!code) return [home];
    return [
        home,
        { title: 'Overview', href: show(code), icon: Home },
        { title: 'Calendar', href: calendar(code), icon: CalendarDays },
        { title: 'Bookings', href: bookings(code), icon: BookOpen },
        { title: 'Statements', href: statements(code), icon: FileText },
        { title: 'Forecast', href: forecast(code), icon: ChartNoAxesCombined },
    ];
}
