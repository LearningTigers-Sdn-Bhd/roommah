import { Link, usePage } from '@inertiajs/react';
import { show as dashboardShow } from '@/actions/App/Http/Controllers/FrontDesk/DashboardController';
import {
    rooms,
    timeline,
} from '@/actions/App/Http/Controllers/FrontDesk/StayViewController';
import { cn } from '@/lib/utils';

export function FrontDeskNav({ property }: { property: string }) {
    const pathname = usePage().url.split('?')[0];
    const tabs = [
        { label: 'Dashboard', href: dashboardShow.url(property) },
        { label: 'Room board', href: rooms.url(property) },
        { label: 'Timeline', href: timeline.url(property) },
    ];

    return (
        <nav aria-label="Front desk views" className="overflow-x-auto border-b">
            <ul className="flex min-w-max items-center gap-1">
                {tabs.map((tab) => {
                    const active = pathname === tab.href;
                    return (
                        <li key={tab.href}>
                            <Link
                                href={tab.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'inline-flex items-center border-b-2 px-3 py-2 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:outline-none',
                                    active
                                        ? 'border-primary text-foreground'
                                        : 'border-transparent text-muted-foreground hover:border-border hover:text-foreground',
                                )}
                            >
                                {tab.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
