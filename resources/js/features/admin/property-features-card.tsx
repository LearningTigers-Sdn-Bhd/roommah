import { useGuestRequest } from '@/hooks/use-guest-request';
import * as assistantApi from '@/routes/ai-assistant/admin';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { OfficeTabs } from '@/components/app/office-tabs';
import { BookingModeChoices } from './booking-mode-choices';
import { AssistantPermissions } from './assistant-permissions';
import { StatusBadge } from '@/components/app/status-badge';
import { update as updateBookingEngine } from '@/routes/admin/properties/booking-engine-mode';
import { feature as channelsFeature } from '@/routes/admin/properties/channels';
import { feature as doorLocksFeature } from '@/routes/admin/properties/door-locks';
import { feature as dormBedsFeature } from '@/routes/admin/properties/dorm-beds';
import { feature as eInvoicingFeature } from '@/routes/admin/properties/e-invoicing';
import { feature as facilitiesFeature } from '@/routes/admin/properties/facilities';
import { feature as mealsFeature } from '@/routes/admin/properties/meals';
import { feature as packagesFeature } from '@/routes/admin/properties/packages';
import { feature as selfCheckInFeature } from '@/routes/admin/properties/self-check-in';
import { feature as transportationFeature } from '@/routes/admin/properties/transportation';
import { feature as unitOwnersFeature } from '@/routes/admin/properties/unit-owners';
import { feature as walkInFeature } from '@/routes/admin/properties/walk-in-booking';

export type PropertyFeatureFlags = {
    bookingEngine: boolean;
    bookingEngineMode: string | null;
    channels: boolean;
    doorLocks: boolean;
    dormBeds: boolean;
    eInvoicing: boolean;
    facilities: boolean;
    meals: boolean;
    packages: boolean;
    selfCheckIn: boolean;
    transportationModes: string[];
    unitOwners: boolean;
    walkInBooking: boolean;
};

import { Switch } from '@/components/ui/switch';
import {
    BedSingle,
    ReceiptText,
    Globe,
    Bot,
    Network,
    KeyRound,
    DoorOpen,
    MonitorSmartphone,
    CalendarCheck,
    Utensils,
    Package,
    Ship,
    Bus,
    Users,
    type LucideIcon,
} from 'lucide-react';
export type Assistant = {
    active: boolean;
    key_configured: boolean;
    connections: number;
    scopes: { scope: string; allowed: boolean }[];
};

type Feature = {
    key: string;
    label: string;
    description: string;
    active: boolean;
    icon: LucideIcon;
    onToggle: (next: boolean) => void;
};
const sections = [
    {
        title: 'Sales and channels',
        note: 'How guests find and book the property',
        keys: ['bookingEngine', 'channels'],
    },
    {
        title: 'Guest experience',
        note: 'What guests use during their stay',
        keys: [
            'assistant',
            'doorLocks',
            'selfCheckIn',
            'walkInBooking',
            'meals',
        ],
    },
    {
        title: 'Operations',
        note: 'Running the property day to day',
        keys: ['dormBeds', 'facilities', 'packages', 'boat', 'road'],
    },
    {
        title: 'Finance and ownership',
        note: 'Tax invoices, statements and revenue sharing',
        keys: ['eInvoicing', 'unitOwners'],
    },
];

export function PropertyFeaturesCard({
    propertyCode,
    assistant,
    doorAutomation,
    features,
    locked,
}: {
    propertyCode: string;
    assistant: Assistant | null;
    doorAutomation: boolean | null;
    features: PropertyFeatureFlags;
    locked: boolean;
}) {
    const { send, message } = useGuestRequest();
    const [ai, setAi] = useState(assistant);
    const allowed = (scope: string) =>
        ai?.scopes.some((s) => s.scope === scope && s.allowed) ?? false;
    async function saveAi(active: boolean, scope: string, allow: boolean) {
        if (!ai) return;
        setBusyKey('assistant');
        setError('');
        try {
            if (
                await send(assistantApi.settings(propertyCode), {
                    active,
                    scope,
                    allowed: allow,
                })
            ) {
                if (scope === 'api' || active !== ai.active)
                    router.reload({ only: ['propertyNav'] });
                setAi({
                    ...ai,
                    active,
                    scopes: [
                        ...ai.scopes.filter((s) => s.scope !== scope),
                        { scope, allowed: allow },
                    ],
                });
            }
        } finally {
            setBusyKey(null);
        }
    }
    const [filter, setFilter] = useState('All');
    const [busyKey, setBusyKey] = useState<string | null>(null);
    const [error, setError] = useState('');

    function postToggle(
        key: string,
        route: { url: string; method: 'post' | 'put' },
        payload: Record<string, boolean | string | string[]>,
    ) {
        setBusyKey(key);
        setError('');
        router.visit(route.url, {
            method: route.method,
            data: payload,
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onError: (errors) => setError(Object.values(errors).join(' ')),
            onFinish: () => setBusyKey(null),
        });
    }

    function toggleMode(mode: string, next: boolean) {
        const modes = features.transportationModes.filter(
            (value) => value !== mode,
        );
        postToggle(mode, transportationFeature(propertyCode), {
            modes: next ? [...modes, mode] : modes,
        });
    }
    const rows: Feature[] = [
        {
            key: 'bookingEngine',
            label: 'Booking engine',
            description: 'Accept direct bookings through a public site or API.',
            active: features.bookingEngine,
            icon: Globe,
            onToggle: (enabled) =>
                postToggle('bookingEngine', updateBookingEngine(propertyCode), {
                    enabled,
                }),
        },
        {
            key: 'boat',
            label: 'Boats',
            description: 'Schedule boat transfers for guests.',
            active: features.transportationModes.includes('boat'),
            icon: Ship,
            onToggle: (next) => toggleMode('boat', next),
        },
        {
            key: 'road',
            label: 'Land transfers',
            description: 'Arrange road transport for guests.',
            active: features.transportationModes.includes('road'),
            icon: Bus,
            onToggle: (next) => toggleMode('road', next),
        },
        {
            key: 'channels',
            icon: Network,
            label: 'Channel manager',
            description: 'OTA connections and Channex sync.',
            active: features.channels,
            onToggle: (next) =>
                postToggle('channels', channelsFeature(propertyCode), {
                    active: next,
                }),
        },
        {
            key: 'unitOwners',
            icon: Users,
            label: 'Unit owners',
            description: 'Owner statements, shares and owner portal.',
            active: features.unitOwners,
            onToggle: (next) =>
                postToggle('unitOwners', unitOwnersFeature(propertyCode), {
                    active: next,
                }),
        },
        {
            key: 'doorLocks',
            icon: KeyRound,
            label: 'Door locks',
            description: 'TTLock integration and automatic PINs.',
            active: features.doorLocks,
            onToggle: (next) =>
                postToggle('doorLocks', doorLocksFeature(propertyCode), {
                    enabled: next,
                }),
        },
        {
            key: 'selfCheckIn',
            icon: DoorOpen,
            label: 'Self check-in',
            description: 'Guest self check-in links and registration.',
            active: features.selfCheckIn,
            onToggle: (next) =>
                postToggle('selfCheckIn', selfCheckInFeature(propertyCode), {
                    enabled: next,
                }),
        },
        {
            key: 'walkInBooking',
            icon: MonitorSmartphone,
            label: 'Walk-in booking',
            description:
                'Self-service walk-in bookings on kiosk/self check-in.',
            active: features.walkInBooking,
            onToggle: (next) =>
                postToggle('walkInBooking', walkInFeature(propertyCode), {
                    enabled: next,
                }),
        },
        {
            key: 'dormBeds',
            icon: BedSingle,
            label: 'Dorm beds',
            description:
                'Sell individual beds in shared rooms. Existing dorm room types stay in place when turned off.',
            active: features.dormBeds,
            onToggle: (enabled) =>
                postToggle('dormBeds', dormBedsFeature(propertyCode), {
                    enabled,
                }),
        },
        {
            key: 'eInvoicing',
            icon: ReceiptText,
            label: 'E-invoicing',
            description:
                'Let the property set up MyInvois in Finance. Turning this off pauses submissions and status checks.',
            active: features.eInvoicing,
            onToggle: (enabled) =>
                postToggle('eInvoicing', eInvoicingFeature(propertyCode), {
                    enabled,
                }),
        },
        {
            key: 'facilities',
            icon: CalendarCheck,
            label: 'Facilities',
            description: 'Bookable facilities and sessions.',
            active: features.facilities,
            onToggle: (next) =>
                postToggle('facilities', facilitiesFeature(propertyCode), {
                    active: next,
                }),
        },
        {
            key: 'meals',
            icon: Utensils,
            label: 'Meals',
            description: 'Meal periods and dining extras.',
            active: features.meals,
            onToggle: (next) =>
                postToggle('meals', mealsFeature(propertyCode), {
                    active: next,
                }),
        },
        {
            key: 'packages',
            icon: Package,
            label: 'Packages',
            description: 'Bundled stay packages.',
            active: features.packages,
            onToggle: (next) =>
                postToggle('packages', packagesFeature(propertyCode), {
                    active: next,
                }),
        },
    ];

    if (ai)
        rows.push({
            key: 'assistant',
            label: 'AI assistant',
            description:
                'Guest questions, stay details, quotes and API access.',
            icon: Bot,
            active: ai.active,
            onToggle: (next) => saveAi(next, 'concierge', allowed('concierge')),
        });
    const matches = (row: Feature, value: string) =>
        value === 'All' || row.active === (value === 'On');
    const groups = sections
        .map((group) => ({
            ...group,
            items: group.keys.flatMap((key) =>
                rows.filter((row) => row.key === key && matches(row, filter)),
            ),
        }))
        .filter((group) => group.items.length);
    return (
        <div className="grid gap-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground">
                    {locked
                        ? 'Enable two-factor authentication to change features.'
                        : 'Switch features on or off for this property. Changes save automatically.'}
                </p>
                <OfficeTabs
                    variant="segmented"
                    label="Filter features"
                    items={['All', 'On', 'Off'].map((label) => ({
                        label,
                        count: rows.filter((row) => matches(row, label)).length,
                        active: filter === label,
                        onSelect: () => setFilter(label),
                    }))}
                />
            </div>
            {message && (
                <p role="alert" className="text-sm text-destructive">
                    {message}
                </p>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            {groups.map((group) => (
                <section
                    key={group.title}
                    aria-label={group.title}
                    className="grid gap-2"
                >
                    <div>
                        <h2 className="font-semibold">{group.title}</h2>
                        <p className="text-sm text-muted-foreground">
                            {group.note}
                        </p>
                    </div>
                    <ul className="divide-y overflow-hidden rounded-xl border bg-card">
                        {group.items.map((row) => {
                            const Icon = row.icon;
                            return (
                                <li key={row.key} className="p-4 sm:px-5">
                                    <div className="flex items-start gap-3.5">
                                        <span
                                            className={`grid size-10 shrink-0 place-items-center rounded-lg ${row.active ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'}`}
                                        >
                                            <Icon
                                                aria-hidden
                                                className="size-5"
                                            />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <h3 className="flex flex-wrap items-center gap-2 font-medium">
                                                {row.label}
                                                <StatusBadge
                                                    tone={
                                                        row.active
                                                            ? 'success'
                                                            : 'neutral'
                                                    }
                                                >
                                                    {row.active ? 'On' : 'Off'}
                                                </StatusBadge>
                                            </h3>
                                            <p className="text-sm text-muted-foreground">
                                                {row.description}
                                            </p>
                                        </div>
                                        <Switch
                                            aria-label={row.label}
                                            aria-busy={busyKey === row.key}
                                            disabled={
                                                locked || busyKey !== null
                                            }
                                            checked={row.active}
                                            onCheckedChange={row.onToggle}
                                            className="mt-1 scale-110 cursor-pointer"
                                        />
                                    </div>
                                    {row.active &&
                                        row.key === 'assistant' &&
                                        ai && (
                                            <div className="mt-4 ml-5 grid gap-5 border-l pl-6">
                                                <AssistantPermissions
                                                    code={propertyCode}
                                                    assistant={ai}
                                                    disabled={
                                                        locked ||
                                                        busyKey !== null
                                                    }
                                                    onChange={(scope, next) =>
                                                        saveAi(
                                                            true,
                                                            scope,
                                                            next,
                                                        )
                                                    }
                                                />
                                            </div>
                                        )}
                                    {row.active &&
                                        row.key === 'bookingEngine' && (
                                            <div className="mt-4 ml-5 border-l pl-6">
                                                <BookingModeChoices
                                                    mode={
                                                        features.bookingEngineMode
                                                    }
                                                    disabled={
                                                        locked ||
                                                        busyKey !== null
                                                    }
                                                    onChange={(mode) =>
                                                        postToggle(
                                                            'bookingEngineMode',
                                                            updateBookingEngine(
                                                                propertyCode,
                                                            ),
                                                            { mode },
                                                        )
                                                    }
                                                />
                                            </div>
                                        )}
                                    {row.active && row.key === 'doorLocks' && (
                                        <div className="mt-4 ml-5 flex flex-wrap items-center justify-between gap-3 border-l pl-6 text-sm">
                                            <div>
                                                <h4 className="font-medium">
                                                    TTLock
                                                </h4>
                                                <p className="text-muted-foreground">
                                                    {doorAutomation === null
                                                        ? 'Connect a TTLock account in the property’s door lock settings.'
                                                        : 'Automatic guest PINs are managed in the property’s door lock settings.'}
                                                </p>
                                            </div>
                                            <StatusBadge
                                                tone={
                                                    doorAutomation
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {doorAutomation === null
                                                    ? 'Not connected'
                                                    : doorAutomation
                                                      ? 'Automation on'
                                                      : 'Automation off'}
                                            </StatusBadge>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </section>
            ))}
            {!groups.length && (
                <p className="p-6 text-center text-muted-foreground">
                    No features are {filter.toLowerCase()}. Choose All to see
                    every feature.
                </p>
            )}
        </div>
    );
}
