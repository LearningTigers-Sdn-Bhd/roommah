import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { update as updateBookingEngine } from '@/routes/admin/properties/booking-engine-mode';
import { feature as channelsFeature } from '@/routes/admin/properties/channels';
import { feature as doorLocksFeature } from '@/routes/admin/properties/door-locks';
import { feature as facilitiesFeature } from '@/routes/admin/properties/facilities';
import { feature as mealsFeature } from '@/routes/admin/properties/meals';
import { feature as packagesFeature } from '@/routes/admin/properties/packages';
import { update as updatePartner } from '@/routes/admin/properties/partner';
import { feature as selfCheckInFeature } from '@/routes/admin/properties/self-check-in';
import { feature as transportationFeature } from '@/routes/admin/properties/transportation';
import { feature as unitOwnersFeature } from '@/routes/admin/properties/unit-owners';
import { feature as walkInFeature } from '@/routes/admin/properties/walk-in-booking';

export type PropertyFeatureFlags = {
    bookingEngine: boolean;
    bookingEngineMode: string | null;
    channels: boolean;
    doorLocks: boolean;
    facilities: boolean;
    meals: boolean;
    packages: boolean;
    selfCheckIn: boolean;
    transportationModes: string[];
    unitOwners: boolean;
    walkInBooking: boolean;
};

type PartnerOption = { id: number; name: string };

export function PropertyFeaturesCard({
    propertyCode,
    features,
    partnerId,
    partners,
    locked,
}: {
    propertyCode: string;
    features: PropertyFeatureFlags;
    partnerId: number | null;
    partners: PartnerOption[];
    locked: boolean;
}) {
    const [busyKey, setBusyKey] = useState<string | null>(null);
    const [transportModes, setTransportModes] = useState<string[]>(
        features.transportationModes,
    );
    const [bookingMode, setBookingMode] = useState(
        features.bookingEngineMode ?? 'microsite',
    );
    const partnerForm = useForm({
        partner_id: partnerId ? String(partnerId) : '',
    });

    function postToggle(
        key: string,
        route: { url: string; method: 'post' | 'put' },
        payload: Record<string, boolean | string | string[]>,
    ) {
        setBusyKey(key);
        router.visit(route.url, {
            method: route.method,
            data: payload,
            preserveScroll: true,
            onFinish: () => setBusyKey(null),
        });
    }

    const toggleRows: {
        key: string;
        label: string;
        description: string;
        active: boolean;
        onToggle: (next: boolean) => void;
    }[] = [
        {
            key: 'channels',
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
            key: 'facilities',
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
            label: 'Packages',
            description: 'Bundled stay packages.',
            active: features.packages,
            onToggle: (next) =>
                postToggle('packages', packagesFeature(propertyCode), {
                    active: next,
                }),
        },
    ];

    function toggleTransportMode(mode: string, checked: boolean) {
        setTransportModes((prev) =>
            checked
                ? Array.from(new Set([...prev, mode]))
                : prev.filter((m) => m !== mode),
        );
    }

    return (
        <div className="grid gap-6">
            <section className="grid gap-4 rounded-xl border p-5">
                <div>
                    <h2 className="font-semibold">Partner assignment</h2>
                    <p className="text-sm text-muted-foreground">
                        Assign an active partner for support and portfolio
                        visibility.
                    </p>
                </div>
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        partnerForm.transform((data) => ({
                            partner_id: data.partner_id
                                ? Number(data.partner_id)
                                : null,
                        }));
                        partnerForm.submit(updatePartner(propertyCode), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <label className="grid min-w-56 gap-1.5 text-sm">
                        Active partner
                        <select
                            disabled={locked || partnerForm.processing}
                            className="rounded-md border bg-background px-3 py-2 text-sm"
                            value={partnerForm.data.partner_id}
                            onChange={(e) =>
                                partnerForm.setData(
                                    'partner_id',
                                    e.target.value,
                                )
                            }
                        >
                            <option value="">No partner assigned</option>
                            {partnerId &&
                                !partners.some((p) => p.id === partnerId) && (
                                    <option value={String(partnerId)}>
                                        Current partner (not active)
                                    </option>
                                )}
                            {partners.map((p) => (
                                <option key={p.id} value={String(p.id)}>
                                    {p.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={partnerForm.errors.partner_id} />
                    </label>
                    <Button
                        type="submit"
                        variant="secondary"
                        disabled={locked || partnerForm.processing}
                    >
                        {partnerForm.processing ? 'Saving…' : 'Save partner'}
                    </Button>
                </form>
            </section>

            <section className="grid gap-4 rounded-xl border p-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="font-semibold">Booking engine</h2>
                        <p className="text-sm text-muted-foreground">
                            Control online booking availability and mode.
                        </p>
                    </div>
                    <StatusBadge
                        tone={features.bookingEngine ? 'success' : 'neutral'}
                    >
                        {features.bookingEngine ? 'Enabled' : 'Disabled'}
                    </StatusBadge>
                </div>
                <div className="flex flex-wrap items-end gap-3">
                    <ConfirmButton
                        variant="outline"
                        disabled={locked || busyKey !== null}
                        title={
                            features.bookingEngine
                                ? 'Disable booking engine?'
                                : 'Enable booking engine?'
                        }
                        description="This immediately changes whether online bookings are available for this property."
                        confirmLabel={
                            features.bookingEngine ? 'Disable' : 'Enable'
                        }
                        onConfirm={() =>
                            postToggle(
                                'bookingEngine',
                                updateBookingEngine(propertyCode),
                                { enabled: !features.bookingEngine },
                            )
                        }
                    >
                        {features.bookingEngine ? 'Disable' : 'Enable'}
                    </ConfirmButton>
                    {features.bookingEngine && (
                        <div className="flex flex-wrap items-end gap-2">
                            <label className="grid gap-1 text-sm">
                                Mode
                                <select
                                    disabled={locked || busyKey !== null}
                                    className="rounded-md border bg-background px-3 py-2 text-sm"
                                    value={bookingMode}
                                    onChange={(e) =>
                                        setBookingMode(e.target.value)
                                    }
                                >
                                    <option value="microsite">Microsite</option>
                                    <option value="api-only">API only</option>
                                </select>
                            </label>
                            <ConfirmButton
                                variant="secondary"
                                disabled={locked || busyKey !== null}
                                title="Change booking engine mode?"
                                description="Switching modes unpublishes the current site and revokes API-only tokens when moving back to Microsite."
                                confirmLabel="Update mode"
                                onConfirm={() =>
                                    postToggle(
                                        'bookingEngineMode',
                                        updateBookingEngine(propertyCode),
                                        { mode: bookingMode },
                                    )
                                }
                            >
                                Save mode
                            </ConfirmButton>
                        </div>
                    )}
                </div>
            </section>

            <section className="grid gap-4 rounded-xl border p-5">
                <div>
                    <h2 className="font-semibold">Property modules</h2>
                    <p className="text-sm text-muted-foreground">
                        Turn modules on or off for this property. Existing data
                        is preserved when a module is turned off.
                    </p>
                </div>
                <ul className="divide-y rounded-lg border">
                    {toggleRows.map((row) => (
                        <li
                            key={row.key}
                            className="flex flex-wrap items-center justify-between gap-3 p-3.5 text-sm"
                        >
                            <div className="min-w-0">
                                <p className="font-medium">{row.label}</p>
                                <p className="text-xs text-muted-foreground">
                                    {row.description}
                                </p>
                            </div>
                            <div className="flex items-center gap-3">
                                <StatusBadge
                                    tone={row.active ? 'success' : 'neutral'}
                                >
                                    {row.active ? 'On' : 'Off'}
                                </StatusBadge>
                                <ConfirmButton
                                    size="sm"
                                    variant="outline"
                                    disabled={locked || busyKey !== null}
                                    title={`${row.active ? 'Disable' : 'Enable'} ${row.label}?`}
                                    description={`This will turn ${row.label.toLowerCase()} ${row.active ? 'off' : 'on'} for ${propertyCode}.`}
                                    confirmLabel={
                                        row.active ? 'Turn off' : 'Turn on'
                                    }
                                    onConfirm={() => row.onToggle(!row.active)}
                                >
                                    {row.active ? 'Turn off' : 'Turn on'}
                                </ConfirmButton>
                            </div>
                        </li>
                    ))}
                    <li className="flex flex-wrap items-center justify-between gap-3 p-3.5 text-sm">
                        <div className="min-w-0">
                            <p className="font-medium">Transportation</p>
                            <p className="text-xs text-muted-foreground">
                                Enable boat or land transfer modes. Uncheck both
                                to disable.
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-4">
                            {[
                                { value: 'boat', label: 'Boats' },
                                { value: 'road', label: 'Land transfers' },
                            ].map((mode) => (
                                <label
                                    key={mode.value}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        disabled={locked || busyKey !== null}
                                        checked={transportModes.includes(
                                            mode.value,
                                        )}
                                        onCheckedChange={(checked) =>
                                            toggleTransportMode(
                                                mode.value,
                                                Boolean(checked),
                                            )
                                        }
                                    />
                                    {mode.label}
                                </label>
                            ))}
                            <Button
                                size="sm"
                                variant="secondary"
                                disabled={locked || busyKey !== null}
                                onClick={() =>
                                    postToggle(
                                        'transportation',
                                        transportationFeature(propertyCode),
                                        { modes: transportModes },
                                    )
                                }
                            >
                                Save
                            </Button>
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    );
}
