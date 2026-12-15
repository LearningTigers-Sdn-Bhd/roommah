import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { show as propertyShow } from '@/routes/admin/properties';
import { cancel, start, stop } from '@/routes/admin/properties/commissions';

type Period = {
    id: number;
    service: string;
    serviceLabel: string;
    startsOn: string;
    endsOn: string | null;
    hasStarted: boolean;
    createdBy: string | null;
};

type ServiceSummary = {
    service: string;
    label: string;
    currentRate: string | null;
    activePeriod: Period | null;
};

type Props = {
    property: { code: string; name: string };
    services: ServiceSummary[];
    history: Period[];
};

export default function AdminPropertyCommissions({
    property,
    services,
    history,
}: Props) {
    const startForm = useForm({
        service: services[0]?.service ?? 'booking_engine',
        starts_on: new Date().toISOString().slice(0, 10),
    });
    const [stopDates, setStopDates] = useState<Record<number, string>>({});
    const [busyId, setBusyId] = useState<number | null>(null);

    function submitStart(e: React.FormEvent) {
        e.preventDefault();
        startForm.submit(start(property.code), { preserveScroll: true });
    }

    function stopPeriod(periodId: number) {
        const endsOn = stopDates[periodId];
        if (!endsOn) return;
        setBusyId(periodId);
        router.put(
            stop.url({ property: property.code, commissionPeriod: periodId }),
            { ends_on: endsOn },
            { preserveScroll: true, onFinish: () => setBusyId(null) },
        );
    }

    function cancelPeriod(periodId: number) {
        setBusyId(periodId);
        router.delete(
            cancel.url({ property: property.code, commissionPeriod: periodId }),
            { preserveScroll: true, onFinish: () => setBusyId(null) },
        );
    }

    return (
        <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Commissions · ${property.name}`} />
            <div className="text-sm">
                <Link href={propertyShow(property.code)} className="underline">
                    {property.name} ({property.code})
                </Link>
            </div>
            <PageHeader
                title="Property commission arrangements"
                description="Start, stop or cancel commission billing periods for this property."
            />

            <div className="grid gap-4 sm:grid-cols-2">
                {services.map((svc) => (
                    <section
                        key={svc.service}
                        className="grid gap-2 rounded-xl border p-5 text-sm"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-semibold">{svc.label}</h2>
                            <StatusBadge
                                tone={svc.activePeriod ? 'success' : 'neutral'}
                            >
                                {svc.activePeriod
                                    ? 'Active / scheduled'
                                    : 'Off'}
                            </StatusBadge>
                        </div>
                        <p className="text-muted-foreground">
                            Current platform rate:{' '}
                            <strong>
                                {svc.currentRate
                                    ? `${svc.currentRate}%`
                                    : 'Not set'}
                            </strong>
                        </p>
                        {svc.activePeriod && (
                            <p className="text-xs text-muted-foreground">
                                Starts{' '}
                                <DateText value={svc.activePeriod.startsOn} />
                                {svc.activePeriod.endsOn && (
                                    <>
                                        {' '}
                                        · Ends{' '}
                                        <DateText
                                            value={svc.activePeriod.endsOn}
                                        />
                                    </>
                                )}
                            </p>
                        )}
                    </section>
                ))}
            </div>

            <form
                onSubmit={submitStart}
                className="grid gap-3 rounded-xl border p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="commission-service">Service</Label>
                    <select
                        id="commission-service"
                        className="rounded-md border bg-background px-3 py-2 text-sm"
                        value={startForm.data.service}
                        onChange={(e) =>
                            startForm.setData('service', e.target.value)
                        }
                        disabled={startForm.processing}
                    >
                        {services.map((s) => (
                            <option key={s.service} value={s.service}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                    <InputError message={startForm.errors.service} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="commission-starts-on">Starts on</Label>
                    <Input
                        id="commission-starts-on"
                        type="date"
                        value={startForm.data.starts_on}
                        onChange={(e) =>
                            startForm.setData('starts_on', e.target.value)
                        }
                        disabled={startForm.processing}
                        required
                    />
                    <InputError message={startForm.errors.starts_on} />
                </div>
                <Button type="submit" disabled={startForm.processing}>
                    {startForm.processing ? 'Starting…' : 'Start period'}
                </Button>
            </form>

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">Period history</h2>
                {!history.length ? (
                    <EmptyState title="No commission periods recorded" />
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">Service</th>
                                    <th className="px-4 py-2.5">Starts</th>
                                    <th className="px-4 py-2.5">Ends</th>
                                    <th className="px-4 py-2.5">Created by</th>
                                    <th className="px-4 py-2.5 text-right">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {history.map((period) => (
                                    <tr key={period.id}>
                                        <td className="px-4 py-2.5 font-medium">
                                            {period.serviceLabel}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <DateText value={period.startsOn} />
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {period.endsOn ? (
                                                <DateText
                                                    value={period.endsOn}
                                                />
                                            ) : (
                                                'Ongoing'
                                            )}
                                        </td>
                                        <td className="px-4 py-2.5 text-muted-foreground">
                                            {period.createdBy ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <div className="flex flex-wrap items-center justify-end gap-2">
                                                {period.hasStarted &&
                                                    !period.endsOn && (
                                                        <>
                                                            <Input
                                                                type="date"
                                                                aria-label="End date"
                                                                className="w-36"
                                                                value={
                                                                    stopDates[
                                                                        period
                                                                            .id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(e) =>
                                                                    setStopDates(
                                                                        (
                                                                            prev,
                                                                        ) => ({
                                                                            ...prev,
                                                                            [period.id]:
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                        }),
                                                                    )
                                                                }
                                                            />
                                                            <ConfirmButton
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    busyId ===
                                                                        period.id ||
                                                                    !stopDates[
                                                                        period
                                                                            .id
                                                                    ]
                                                                }
                                                                title="Stop commission period?"
                                                                description="Sets the end date for this commission arrangement."
                                                                confirmLabel="Stop period"
                                                                onConfirm={() =>
                                                                    stopPeriod(
                                                                        period.id,
                                                                    )
                                                                }
                                                            >
                                                                Stop
                                                            </ConfirmButton>
                                                        </>
                                                    )}
                                                {!period.hasStarted && (
                                                    <ConfirmButton
                                                        size="sm"
                                                        variant="destructive"
                                                        disabled={
                                                            busyId === period.id
                                                        }
                                                        title="Cancel scheduled period?"
                                                        description="Removes this unstarted commission period."
                                                        confirmLabel="Cancel period"
                                                        onConfirm={() =>
                                                            cancelPeriod(
                                                                period.id,
                                                            )
                                                        }
                                                    >
                                                        Cancel
                                                    </ConfirmButton>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </main>
    );
}
