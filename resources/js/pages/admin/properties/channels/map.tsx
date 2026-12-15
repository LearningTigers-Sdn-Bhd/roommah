import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { PageHeader } from '@/components/app/page-header';
import InputError from '@/components/app/input-error';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    choicesFor,
    makePrimary,
    toLines,
    withPrimaries,
    type MapOption,
    type MapRow,
} from '@/features/channels/mapping-lines';
import {
    activate,
    disconnect,
    pause,
    show as channelsShow,
    unmappedRatePlan,
} from '@/routes/admin/properties/channels';
import { save } from '@/routes/admin/properties/channels/mapping';

type Props = {
    propertyCode: string;
    connection: {
        id: number;
        otaName: string;
        status: string;
        hotelId: string | null;
        unmappedRatePlanId: string | null;
    };
    rows: MapRow[];
    options: MapOption[];
    rateParams: string[];
    rateTypes: {
        value?: string;
        id?: string;
        title?: string;
        label?: string;
    }[];
    unmappedRatePlans: { value: string; label: string }[];
};

export default function AdminChannelMap({
    propertyCode,
    connection,
    rows,
    options,
    rateParams,
    rateTypes,
    unmappedRatePlans,
}: Props) {
    const { adminRequiresTwoFactor, errors } = usePage().props;
    const locked = Boolean(adminRequiresTwoFactor);
    const usesPrimary = rateParams.includes('primary_occ');
    const [draft, setDraft] = useState<MapRow[]>(rows);
    const [busy, setBusy] = useState(false);
    const unmappedForm = useForm({
        rate_plan_id: connection.unmappedRatePlanId ?? '',
    });

    function updateRow(key: string, patch: Partial<MapRow>) {
        setDraft((prev) =>
            withPrimaries(
                prev.map((row) =>
                    row.key === key ? { ...row, ...patch } : row,
                ),
            ),
        );
    }

    function saveMappings() {
        setBusy(true);
        router.post(
            save.url({ property: propertyCode, connection: connection.id }),
            { lines: toLines(draft, options) },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    function postLifecycle(url: string) {
        setBusy(true);
        router.post(
            url,
            {},
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Map ${connection.otaName}`} />
            <div className="text-sm">
                <Link href={channelsShow(propertyCode)} className="underline">
                    Back to channels ({propertyCode})
                </Link>
            </div>
            <PageHeader
                title={`Map ${connection.otaName}`}
                description={
                    connection.hotelId
                        ? `Hotel ID: ${connection.hotelId}`
                        : 'Assign Roommah room types and rate plans to each OTA rate line.'
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusBadge
                            tone={
                                connection.status === 'active'
                                    ? 'success'
                                    : connection.status === 'paused'
                                      ? 'warning'
                                      : 'neutral'
                            }
                        >
                            {connection.status}
                        </StatusBadge>
                        {!locked && connection.status !== 'active' && (
                            <ConfirmButton
                                size="sm"
                                disabled={busy}
                                title={`Activate ${connection.otaName}?`}
                                description="Starts live sync for this connection."
                                confirmLabel="Activate"
                                onConfirm={() =>
                                    postLifecycle(
                                        activate.url({
                                            property: propertyCode,
                                            connection: connection.id,
                                        }),
                                    )
                                }
                            >
                                Activate
                            </ConfirmButton>
                        )}
                        {!locked && connection.status === 'active' && (
                            <ConfirmButton
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                title={`Pause ${connection.otaName}?`}
                                description="Pauses live sync for this connection."
                                confirmLabel="Pause"
                                onConfirm={() =>
                                    postLifecycle(
                                        pause.url({
                                            property: propertyCode,
                                            connection: connection.id,
                                        }),
                                    )
                                }
                            >
                                Pause
                            </ConfirmButton>
                        )}
                        {!locked && (
                            <ConfirmButton
                                size="sm"
                                variant="destructive"
                                disabled={busy}
                                title={`Disconnect ${connection.otaName}?`}
                                description="Disconnects this OTA channel from the property."
                                confirmLabel="Disconnect"
                                onConfirm={() =>
                                    postLifecycle(
                                        disconnect.url({
                                            property: propertyCode,
                                            connection: connection.id,
                                        }),
                                    )
                                }
                            >
                                Disconnect
                            </ConfirmButton>
                        )}
                    </div>
                }
            />

            <section className="grid gap-4 rounded-xl border p-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="font-semibold">Room & rate plan mapping</h2>
                    {!locked && (
                        <Button disabled={busy} onClick={saveMappings}>
                            {busy ? 'Saving…' : 'Save mapping'}
                        </Button>
                    )}
                </div>
                <InputError
                    role="alert"
                    message={
                        Object.entries(errors).find(([name]) =>
                            name.startsWith('lines'),
                        )?.[1]
                    }
                />
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-3 py-2.5">OTA room</th>
                                <th className="px-3 py-2.5">OTA rate</th>
                                <th className="px-3 py-2.5">Guests</th>
                                <th className="px-3 py-2.5">
                                    Roommah rate plan
                                </th>
                                {usesPrimary && (
                                    <th className="px-3 py-2.5">Primary</th>
                                )}
                                {rateTypes.length > 0 && (
                                    <th className="px-3 py-2.5">Rate type</th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {draft.map((row) => (
                                <tr key={row.key}>
                                    <td className="px-3 py-2.5 font-medium">
                                        {row.roomTitle}
                                    </td>
                                    <td className="px-3 py-2.5">
                                        {row.rateTitle}
                                    </td>
                                    <td className="px-3 py-2.5 tabular-nums">
                                        {row.occupancy ?? 'Any'}
                                    </td>
                                    <td className="px-3 py-2.5">
                                        <select
                                            aria-label={`Map ${row.roomTitle} ${row.rateTitle}, ${row.occupancy ?? 'any'} guests`}
                                            className="w-full min-w-52 rounded-md border bg-background px-2.5 py-1.5 text-sm"
                                            value={row.ratePlanMappingId ?? ''}
                                            disabled={locked || busy}
                                            onChange={(e) =>
                                                updateRow(row.key, {
                                                    ratePlanMappingId:
                                                        e.target.value || null,
                                                })
                                            }
                                        >
                                            <option value="">Not mapped</option>
                                            {choicesFor(row, options).map(
                                                (opt) => (
                                                    <option
                                                        key={opt.value}
                                                        value={opt.value}
                                                    >
                                                        {opt.roomType} ·{' '}
                                                        {opt.ratePlan}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </td>
                                    {usesPrimary && (
                                        <td className="px-3 py-2.5">
                                            <Checkbox
                                                aria-label={`Primary line: ${row.roomTitle} ${row.rateTitle}, ${row.occupancy ?? 'any'} guests`}
                                                checked={row.isPrimary}
                                                disabled={
                                                    locked ||
                                                    busy ||
                                                    !row.ratePlanMappingId
                                                }
                                                onCheckedChange={() =>
                                                    setDraft((prev) =>
                                                        makePrimary(prev, row),
                                                    )
                                                }
                                            />
                                        </td>
                                    )}
                                    {rateTypes.length > 0 && (
                                        <td className="px-3 py-2.5">
                                            <select
                                                aria-label={`Rate type: ${row.roomTitle} ${row.rateTitle}, ${row.occupancy ?? 'any'} guests`}
                                                className="rounded-md border bg-background px-2 py-1.5 text-sm"
                                                value={row.rateType ?? ''}
                                                disabled={
                                                    locked ||
                                                    busy ||
                                                    !row.ratePlanMappingId
                                                }
                                                onChange={(e) =>
                                                    updateRow(row.key, {
                                                        rateType:
                                                            e.target.value ||
                                                            null,
                                                    })
                                                }
                                            >
                                                <option value="">
                                                    Default
                                                </option>
                                                {rateTypes.map((rt) => {
                                                    const val = String(
                                                        rt.value ?? rt.id ?? '',
                                                    );
                                                    return (
                                                        <option
                                                            key={val}
                                                            value={val}
                                                        >
                                                            {rt.label ??
                                                                rt.title ??
                                                                val}
                                                        </option>
                                                    );
                                                })}
                                            </select>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            <section className="grid gap-3 rounded-xl border p-5">
                <div>
                    <h2 className="font-semibold">Unmapped rate fallback</h2>
                    <p className="text-sm text-muted-foreground">
                        Fallback rate plan used when a booking arrives for an
                        unmapped OTA rate.
                    </p>
                </div>
                <form
                    className="flex flex-wrap items-center gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        unmappedForm.transform((d) => ({
                            rate_plan_id: d.rate_plan_id
                                ? Number(d.rate_plan_id)
                                : null,
                        }));
                        unmappedForm.submit(
                            unmappedRatePlan({
                                property: propertyCode,
                                connection: connection.id,
                            }),
                            { preserveScroll: true },
                        );
                    }}
                >
                    <select
                        aria-label="Fallback rate plan"
                        className="min-w-60 rounded-md border bg-background px-3 py-2 text-sm"
                        value={unmappedForm.data.rate_plan_id}
                        disabled={locked || unmappedForm.processing}
                        onChange={(e) =>
                            unmappedForm.setData('rate_plan_id', e.target.value)
                        }
                    >
                        <option value="">None (reject unmapped rates)</option>
                        {unmappedRatePlans.map((rp) => (
                            <option key={rp.value} value={rp.value}>
                                {rp.label}
                            </option>
                        ))}
                    </select>
                    <Button
                        type="submit"
                        variant="secondary"
                        disabled={locked || unmappedForm.processing}
                    >
                        {unmappedForm.processing ? 'Saving…' : 'Save fallback'}
                    </Button>
                </form>
            </section>
        </div>
    );
}
