import { PropertyDetails } from './property-details';
import { useState } from 'react';
import { PropertyManagement } from './property-management';
import type { Navigation } from './property-header';
import { Link, usePage } from '@inertiajs/react';
import {
    BedDouble,
    Handshake,
    Coins,
    Globe,
    Clock,
    Baby,
    CalendarCheck,
    Users,
    DoorOpen,
    CalendarClock,
    ArrowRight,
    CircleCheck,
    CircleAlert,
} from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import type { PropertyFeatureFlags } from '@/features/admin/property-features-card';
import { features as featurePage } from '@/routes/admin/properties';
import { review } from '@/routes/admin/properties/go-live';
import { show as owner } from '@/routes/admin/properties/owner';

export type OverviewProps = {
    property: App.Data.Property.AdminPropertyDetailData;
    settings: App.Data.Property.PropertySettingData | null;
    ageGroups: {
        id: number;
        label: string;
        min_age: number;
        max_age: number;
    }[];
    licences: {
        id: number;
        label: string;
        number: string;
        show_on_documents?: boolean;
    }[];
    logo: { id: number; url: string; name: string } | null;
    photos: { id: number; url: string; name: string }[];
    features: PropertyFeatureFlags;
    partnerId: number | null;
    partners: { id: number; name: string }[];

    overview: {
        businessDate: string;
        team: { name: string; owner: boolean }[];
        ownerInvited: boolean;
        roomCount: number;
        inHouse: number;
        upcoming: number;
        activity: {
            event: string;
            at: string | null;
            actor: string | null;
            staff?: string | null;
            group?: number;
            reason?: string;
            seconds?: number;
            page?: string | null;
        }[];
    };
};
export function PropertyOverview({
    property: p,
    overview: data,
    features,
    settings,
    ageGroups,
    licences,
    photos,
    partners,
    partnerId,
}: OverviewProps) {
    const [action, setAction] = useState<'live' | 'reactivate' | null>(null);
    const { propertyNav, adminRequiresTwoFactor } = usePage<{
        propertyNav: Navigation;
        adminRequiresTwoFactor: boolean;
    }>().props;
    const owners = data.team.filter((user) => user.owner);
    const steps = [];
    if (p.status === 'pending_approval')
        steps.push({
            title: 'Review the go-live request',
            note: 'Check the details before approving this property.',
            href: review(p.code),
            label: 'Review',
        });
    if (p.status === 'suspended')
        steps.push({
            title: 'Operations are paused',
            note: 'Staff cannot access this property until it is reactivated.',
            action: 'reactivate' as const,
            label: 'Reactivate property',
        });
    if (!owners.length)
        steps.push({
            title: data.ownerInvited
                ? 'Owner invitation pending'
                : 'Invite a property owner',
            note: data.ownerInvited
                ? 'The owner has not accepted the invitation yet.'
                : 'Give the owner access to set up the property.',
            href: owner(p.code),
            label: data.ownerInvited ? 'View invitation' : 'Invite owner',
        });
    if (p.status === 'live' && !features.bookingEngine)
        steps.push({
            title: 'Online booking is off',
            note: 'Guests can’t book directly through Roommah.',
            href: featurePage(p.code),
            label: 'Open features',
        });
    if (p.status === 'onboarding')
        steps.push({
            title: 'Setup in progress',
            note: 'Review the property settings before going live.',
            action: 'live' as const,
            label: 'Make property live',
        });
    const facts = [
        {
            label: 'Rooms',
            note: 'Excludes archived rooms',
            value: data.roomCount,
            icon: BedDouble,
        },
        {
            label: 'Team',
            note: 'Active staff members',
            value: data.team.length,
            icon: Users,
        },
        {
            label: 'In house',
            note: 'Stays checked in now',
            value: data.inHouse,
            icon: DoorOpen,
        },
        {
            label: 'Upcoming',
            note: 'Confirmed arrivals ahead',
            value: data.upcoming,
            icon: CalendarClock,
        },
    ];
    const partner = partners.find((item) => item.id === partnerId)?.name;
    const summary = [
        [
            Handshake,
            'Partner',
            partner ?? (partnerId ? 'Assigned partner' : 'Direct'),
        ],
        [Coins, 'Currency', settings?.currency],
        [Globe, 'Time zone', settings?.time_zone],
        [
            Clock,
            'Check-in / out',
            [
                settings?.check_in_time?.slice(0, 5) ?? '—',
                settings?.check_out_time?.slice(0, 5) ?? '—',
            ].join(' / '),
        ],
        [
            Baby,
            'Age groups',
            ageGroups
                .map((g) => g.label + ' (' + g.min_age + '–' + g.max_age + ')')
                .join(', '),
        ],
        [
            CalendarCheck,
            'Online booking',
            features.bookingEngine ? 'Enabled' : 'Off',
        ],
    ] as const;
    const dates = [
        ['Created', p.created_at],
        ['Onboarding started', p.onboarding_started_at],
        ['Went live', p.went_live_at],
        ['Suspended', p.suspended_at],
    ];
    return (
        <>
            <section className="divide-y rounded-xl border bg-card text-sm">
                <div className="flex flex-wrap items-center gap-2 px-4 py-3">
                    <h2 className="font-semibold">Next steps</h2>
                    <span className="text-muted-foreground">
                        {p.status === 'live'
                            ? 'Live · Open for business'
                            : p.status.replaceAll('_', ' ')}
                    </span>
                </div>
                {steps.length === 0 && (
                    <p className="flex items-center gap-2 px-4 py-3">
                        <CircleCheck className="size-4 text-emerald-600" />
                        No outstanding setup tasks.
                    </p>
                )}
                {steps.map((step) => (
                    <div
                        key={step.title}
                        className="flex flex-wrap items-center gap-3 px-4 py-3"
                    >
                        <span className="rounded-full bg-amber-500/10 p-2 text-amber-700 dark:text-amber-400">
                            <CircleAlert className="size-5" />
                        </span>
                        <div className="min-w-44 flex-1">
                            <h3 className="font-medium">{step.title}</h3>
                            <p className="text-muted-foreground">{step.note}</p>
                        </div>
                        {step.action ? (
                            <Button
                                size="sm"
                                onClick={() => setAction(step.action ?? null)}
                            >
                                {step.label}
                            </Button>
                        ) : (
                            <Button asChild size="sm">
                                <Link href={step.href}>
                                    {step.label}
                                    <ArrowRight />
                                </Link>
                            </Button>
                        )}
                    </div>
                ))}
            </section>
            {action && (
                <PropertyManagement
                    action={action}
                    property={propertyNav}
                    locked={adminRequiresTwoFactor}
                    close={() => setAction(null)}
                />
            )}
            <div className="grid grid-cols-2 overflow-hidden rounded-xl border bg-card @3xl:grid-cols-4">
                {facts.map(({ label, note, value, icon: Icon }) => (
                    <div
                        key={label}
                        className="relative grid gap-3 border-b p-4 last:border-b-0 odd:border-r nth-3:border-b-0 @3xl:border-r @3xl:border-b-0 @3xl:last:border-r-0 @5xl:gap-4 @5xl:p-5 @5xl:pr-16"
                    >
                        <div>
                            <h2 className="text-sm font-medium">{label}</h2>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {note}
                            </p>
                        </div>
                        <span className="absolute right-4 bottom-4 rounded-full bg-primary/10 p-2 text-primary @5xl:top-4 @5xl:bottom-auto @5xl:p-2.5">
                            <Icon className="size-4" />
                        </span>
                        <p className="text-3xl font-semibold tracking-tight tabular-nums">
                            {value}
                        </p>
                    </div>
                ))}
            </div>
            <div className="grid items-start gap-5 text-sm @3xl:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
                <PropertyDetails
                    property={p}
                    overview={data}
                    settings={settings}
                    licences={licences}
                    photos={photos}
                />
                <aside className="grid min-w-0 gap-5">
                    <section>
                        <div className="mb-2 flex items-center justify-between">
                            <h2 className="text-base font-semibold">Owners</h2>
                        </div>
                        <div className="divide-y rounded-xl border bg-card">
                            {owners.map(({ name }, i) => (
                                <div
                                    key={i}
                                    className="flex items-center gap-3 p-4"
                                >
                                    <span
                                        aria-hidden
                                        className="grid size-10 shrink-0 place-items-center rounded-full bg-primary/10 font-semibold text-primary"
                                    >
                                        {name
                                            .split(' ')
                                            .slice(0, 2)
                                            .map((part) => part[0])
                                            .join('')
                                            .toUpperCase()}
                                    </span>
                                    <div>
                                        <p className="font-medium wrap-anywhere">
                                            {name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Active owner
                                        </p>
                                    </div>
                                </div>
                            ))}
                            {!owners.length && (
                                <p className="p-4 text-muted-foreground">
                                    {data.ownerInvited
                                        ? 'Invitation pending'
                                        : 'No active owner'}
                                </p>
                            )}
                        </div>
                    </section>
                    <section>
                        <h2 className="mb-2 text-base font-semibold">
                            Summary
                        </h2>
                        <dl className="divide-y rounded-xl border bg-card">
                            {summary.map(([Icon, label, value]) => (
                                <div
                                    className="flex justify-between gap-4 px-4 py-2.5"
                                    key={label}
                                >
                                    <dt className="flex shrink-0 items-center gap-2 text-muted-foreground">
                                        <Icon className="size-4" aria-hidden />
                                        {label}
                                    </dt>
                                    <dd className="text-right wrap-anywhere">
                                        {value || 'Not set'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                    <section>
                        <h2 className="mb-2 text-base font-semibold">
                            Property timeline
                        </h2>
                        <dl className="grid gap-3 rounded-xl border bg-card p-4">
                            {dates.map(
                                ([label, value]) =>
                                    value && (
                                        <div
                                            key={label}
                                            className="flex flex-wrap items-center justify-between gap-2"
                                        >
                                            <dt className="text-muted-foreground">
                                                {label}
                                            </dt>
                                            <dd>
                                                <DateText
                                                    value={value}
                                                    timeZone={
                                                        settings?.time_zone
                                                    }
                                                />
                                            </dd>
                                        </div>
                                    ),
                            )}
                        </dl>
                    </section>
                </aside>
            </div>
        </>
    );
}
