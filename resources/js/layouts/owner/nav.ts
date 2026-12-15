import {
    BarChart3,
    BookOpen,
    Building2,
    CalendarDays,
    ChartNoAxesCombined,
    FileText,
    Home,
} from 'lucide-react';
import {
    bookings,
    calendar,
    forecast,
    index,
    show,
    statements,
    summary,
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
        { title: 'Summary', href: summary(code), icon: BarChart3 },
        { title: 'Statements', href: statements(code), icon: FileText },
        { title: 'Forecast', href: forecast(code), icon: ChartNoAxesCombined },
    ];
}
