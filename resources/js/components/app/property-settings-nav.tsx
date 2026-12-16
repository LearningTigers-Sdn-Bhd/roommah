import { index as meals } from '@/routes/settings/meal-periods';
import { index as transport } from '@/routes/settings/transportation/routes';
import { index as facilities } from '@/routes/settings/facilities';
import { index as activities } from '@/routes/settings/activities';
import { Link, usePage } from '@inertiajs/react';
import { usePermissions } from '@/hooks/use-permissions';
import { cn } from '@/lib/utils';
import { edit as bookingWebsite } from '@/actions/App/Http/Controllers/BookingEngine/BookingSiteSettingsController';
import { index as unitOwners } from '@/actions/App/Http/Controllers/Owners/UnitOwnerController';
import { index as webhooks } from '@/actions/App/Http/Controllers/Webhooks/WebhookEndpointController';
import {
    ageGroups,
    agentPayments,
    business,
    general,
    printing,
    profile,
} from '@/routes/property/settings';
import { index as amenities } from '@/routes/property/settings/amenities';
import { index as doorLocks } from '@/routes/property/settings/door-locks';
import { index as notifications } from '@/routes/property/settings/notifications';
import { index as photos } from '@/routes/property/settings/photos';
import { general as registrationCard } from '@/routes/property/settings/registration-card';
import { index as roles } from '@/routes/property/settings/roles';
import { index as staff } from '@/routes/property/settings/staff';
import { index as guestEmails } from '@/routes/settings/guest-emails';

type SettingsLink = {
    label: string;
    href: string;
    permission: App.Enums.Staff.PermissionEnum;
    matchPrefix?: boolean;
    feature?:
        | 'meals'
        | 'transportation'
        | 'facilities'
        | 'bookingWebsite'
        | 'doorLocks'
        | 'unitOwners';
    /** Support sessions may open only these pages. */
    support?: boolean;
};

type SettingsGroup = {
    title: string;
    items: SettingsLink[];
};

export function PropertySettingsNav() {
    const { url, props } = usePage();
    const property = props.currentProperty;
    const { can } = usePermissions();

    if (!property) {
        return null;
    }

    const code = property.code;
    const pathname = url.split('?')[0];

    const groups: SettingsGroup[] = [
        {
            title: 'Property',
            items: [
                {
                    label: 'General',
                    href: general.url(code),
                    permission: 'settings.manage',
                    support: true,
                },
                {
                    label: 'Business',
                    href: business.url(code),
                    permission: 'settings.manage',
                },
                {
                    label: 'Profile & logo',
                    href: profile.url(code),
                    permission: 'settings.manage',
                    support: true,
                },
                {
                    label: 'Photos',
                    href: photos.url(code),
                    permission: 'settings.manage',
                },
                {
                    label: 'Amenities',
                    href: amenities.url(code),
                    permission: 'settings.manage',
                    support: true,
                },
                {
                    label: 'Age groups',
                    href: ageGroups.url(code),
                    permission: 'settings.manage',
                },
            ],
        },
        {
            title: 'People & access',
            items: [
                {
                    label: 'Staff',
                    href: staff.url(code),
                    permission: 'staff.view',
                    matchPrefix: true,
                },
                {
                    label: 'Roles',
                    href: roles.url(code),
                    permission: 'roles.manage',
                },
                {
                    label: 'Notifications',
                    href: notifications.url(code),
                    permission: 'settings.manage',
                },
            ],
        },
        {
            title: 'Operations',
            items: [
                {
                    label: 'Meal periods',
                    href: meals.url(code),
                    permission: 'settings.manage',
                    feature: 'meals',
                },
                {
                    label: 'Transport',
                    href: transport.url(code),
                    permission: 'settings.manage',
                    feature: 'transportation',
                },
                {
                    label: 'Facilities',
                    href: facilities.url(code),
                    permission: 'settings.manage',
                    feature: 'facilities',
                },
                {
                    label: 'Activities',
                    href: activities.url(code),
                    permission: 'settings.manage',
                    feature: 'facilities',
                },
                {
                    label: 'Door locks',
                    href: doorLocks.url(code),
                    permission: 'settings.manage',
                    feature: 'doorLocks',
                },
                {
                    label: 'Agent payments',
                    href: agentPayments.url(code),
                    permission: 'settings.manage',
                },
                {
                    label: 'Printing',
                    href: printing.url(code),
                    permission: 'settings.manage',
                },
                {
                    label: 'Registration card',
                    href: registrationCard.url(code),
                    permission: 'settings.manage',
                    matchPrefix: true,
                },
                {
                    label: 'Guest emails',
                    href: guestEmails.url(code),
                    permission: 'settings.manage',
                },
            ],
        },
        {
            title: 'Integrations',
            items: [
                {
                    label: 'Booking website',
                    href: bookingWebsite.url(code),
                    permission: 'booking-website.manage',
                    feature: 'bookingWebsite',
                    matchPrefix: true,
                },
                {
                    label: 'Unit owners',
                    href: unitOwners.url(code),
                    permission: 'settings.manage',
                    feature: 'unitOwners',
                    matchPrefix: true,
                },
                {
                    label: 'Webhooks',
                    href: webhooks.url(code),
                    permission: 'settings.manage',
                    matchPrefix: true,
                },
            ],
        },
    ];

    const visibleGroups = groups
        .map((group) => ({
            ...group,
            items: group.items.filter(
                (item) =>
                    can(item.permission) &&
                    (!props.supportAccess || item.support) &&
                    (!item.feature || props.propertyFeatures?.[item.feature]),
            ),
        }))
        .filter((group) => group.items.length > 0);

    if (visibleGroups.length === 0) {
        return null;
    }

    return (
        <nav
            aria-label="Property settings"
            className="grid gap-3 rounded-lg border bg-card p-3 sm:p-4"
        >
            <div className="flex flex-wrap gap-x-6 gap-y-3">
                {visibleGroups.map((group) => (
                    <div key={group.title} className="min-w-0 space-y-1.5">
                        <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                            {group.title}
                        </p>
                        <ul className="flex flex-wrap items-center gap-1">
                            {group.items.map((item) => {
                                const active = item.matchPrefix
                                    ? pathname === item.href ||
                                      pathname.startsWith(`${item.href}/`)
                                    : pathname === item.href;

                                return (
                                    <li key={item.href}>
                                        <Link
                                            href={item.href}
                                            aria-current={
                                                active ? 'page' : undefined
                                            }
                                            className={cn(
                                                'inline-flex rounded-md px-2.5 py-1 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:outline-none',
                                                active
                                                    ? 'bg-primary text-primary-foreground'
                                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                            )}
                                        >
                                            {item.label}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                ))}
            </div>
        </nav>
    );
}
