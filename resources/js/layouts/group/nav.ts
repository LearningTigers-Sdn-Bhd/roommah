import {
    Building2,
    CalendarDays,
    ChartColumn,
    ChartNoAxesCombined,
    FileSpreadsheet,
    LayoutDashboard,
} from 'lucide-react';
import {
    dashboard,
    forecast,
    index,
    propertyReports,
    reports,
    reservations,
} from '@/routes/group';
import type { NavItem } from '@/types/navigation';
export function groupNav(id?: number): NavItem[] {
    const home = { title: 'Groups', href: index(), icon: Building2 };
    if (!id) return [home];
    return [
        home,
        { title: 'Dashboard', href: dashboard(id), icon: LayoutDashboard },
        { title: 'Reservations', href: reservations(id), icon: CalendarDays },
        { title: 'Forecast', href: forecast(id), icon: ChartNoAxesCombined },
        { title: 'Reports', href: reports(id), icon: ChartColumn },
        {
            title: 'Property reports',
            href: propertyReports({ propertyGroup: id, report: 'arrivals' }),
            icon: FileSpreadsheet,
        },
    ];
}
