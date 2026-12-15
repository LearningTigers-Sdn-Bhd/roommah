import { Link, usePage } from '@inertiajs/react';
import { show as facilitiesShow } from '@/actions/App/Http/Controllers/Facilities/ReservationFacilitiesController';
import { show as checkOutShow } from '@/actions/App/Http/Controllers/FrontDesk/GroupCheckOutController';
import { show as folioShow } from '@/actions/App/Http/Controllers/Reservations/ReservationFolioController';
import { show as detailsShow } from '@/actions/App/Http/Controllers/Reservations/ReservationPageController';
import { show as transportShow } from '@/actions/App/Http/Controllers/Transportation/ReservationTransportController';
import { usePermissions } from '@/hooks/use-permissions';
import { cn } from '@/lib/utils';

type NavTab = {
    label: string;
    href: string;
    active: boolean;
};

export function ReservationNav({ reservation }: { reservation: number }) {
    const { url, props } = usePage();
    const { currentProperty, propertyFeatures } = props;
    const { can } = usePermissions();

    if (!currentProperty) return null;

    const params = { property: currentProperty.code, reservation };
    const pathname = url.split('?')[0];
    const tabs: NavTab[] = [];

    if (can('reservations.view')) {
        const detailsHref = detailsShow.url(params);
        tabs.push({
            label: 'Details',
            href: detailsHref,
            active: pathname === detailsHref,
        });

        const folioHref = folioShow.url(params);
        tabs.push({
            label: 'Folio',
            href: folioHref,
            active: pathname === folioHref,
        });
    }

    if (can('reservations.view') && can('front-desk.check-out')) {
        const checkOutHref = checkOutShow.url(params);
        tabs.push({
            label: 'Check-out',
            href: checkOutHref,
            active: pathname === checkOutHref,
        });
    }

    if (can('reservations.view') && propertyFeatures?.facilities) {
        const facilitiesHref = facilitiesShow.url(params);
        tabs.push({
            label: 'Facilities',
            href: facilitiesHref,
            active: pathname === facilitiesHref,
        });
    }

    if (can('reservations.view') && propertyFeatures?.transportation) {
        const transportHref = transportShow.url(params);
        tabs.push({
            label: 'Transport',
            href: transportHref,
            active: pathname === transportHref,
        });
    }

    if (tabs.length <= 1) return null;

    return (
        <nav
            aria-label="Reservation sections"
            className="overflow-x-auto border-b"
        >
            <ul className="flex min-w-max items-center gap-1">
                {tabs.map((tab) => (
                    <li key={tab.href}>
                        <Link
                            href={tab.href}
                            aria-current={tab.active ? 'page' : undefined}
                            className={cn(
                                'inline-flex items-center border-b-2 px-3 py-2 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:outline-none',
                                tab.active
                                    ? 'border-primary text-foreground'
                                    : 'border-transparent text-muted-foreground hover:border-border hover:text-foreground',
                            )}
                        >
                            {tab.label}
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
