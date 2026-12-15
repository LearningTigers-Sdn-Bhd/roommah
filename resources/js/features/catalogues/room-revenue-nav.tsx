import { Link, usePage } from '@inertiajs/react';
import { index as roomRevenueIndex } from '@/routes/catalogues/room-revenue';
import { show as dayUseShow } from '@/routes/catalogues/room-revenue/day-use';
import { show as policyShow } from '@/routes/catalogues/room-revenue/policies';
import { cn } from '@/lib/utils';

const POLICY_TABS = [
    { tab: 'no-show', label: 'No-show' },
    { tab: 'cancellation', label: 'Cancellation' },
    { tab: 'early-departure', label: 'Early departure' },
    { tab: 'late-checkout', label: 'Late check-out' },
] as const;

export function RoomRevenueNav() {
    const { url, props } = usePage();
    const property = props.currentProperty;

    if (!property) {
        return null;
    }

    const pathname = url.split('?')[0];
    const code = property.code;
    const links = [
        { label: 'Room revenue taxes', href: roomRevenueIndex.url(code) },
        { label: 'Day use', href: dayUseShow.url(code) },
        ...POLICY_TABS.map(({ tab, label }) => ({
            label,
            href: policyShow.url({ property: code, tab }),
        })),
    ];

    return (
        <nav
            aria-label="Room revenue sections"
            className="flex flex-wrap gap-1.5"
        >
            {links.map((item) => {
                const active = pathname === item.href;

                return (
                    <Link
                        key={item.href}
                        href={item.href}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            'rounded-md border px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:outline-none',
                            active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                        )}
                    >
                        {item.label}
                    </Link>
                );
            })}
        </nav>
    );
}
