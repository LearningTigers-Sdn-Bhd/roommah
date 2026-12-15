import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { show as propertyShow } from '@/routes/admin/properties';
import {
    activate,
    connect,
    disconnect,
    fullRefresh,
    importBookings,
    mapping,
    pause,
    sync,
} from '@/routes/admin/properties/channels';
import { resolve as resolveAlert } from '@/routes/admin/properties/channels/alerts';
import { remove as removeRatePlan } from '@/routes/admin/properties/channels/rate-plans';
import { retry as retryRevision } from '@/routes/admin/properties/channels/revisions';
import { remove as removeRoomType } from '@/routes/admin/properties/channels/room-types';

type Props = {
    status: {
        configured: boolean;
        status: string;
        statusLabel: string;
        externalPropertyId: string | null;
        pausedUntil: string | null;
        structureSyncedAt: string | null;
        changesSentAt: string | null;
        fullSyncedAt: string | null;
        lastError: string | null;
        waitingChanges: number;
        syncState: string;
        syncDone: number;
        syncTotal: number;
        syncMessage: string | null;
        syncWaiting: boolean;
    };
    otas: {
        otaChannelId: number;
        name: string;
        channexCode: string | null;
        isConnectable: boolean;
        note: string | null;
        connectionId: number | null;
        status: string | null;
        statusLabel: string | null;
        hotelId: string | null;
        lastError: string | null;
        canActivate: boolean;
        canPause: boolean;
        canResume: boolean;
        canConnect: boolean;
        canImport: boolean;
        bookings30d: number;
    }[];
    synced: {
        mappingId: number;
        name: string;
        ratePlans: { id: number; name: string }[];
    }[];
    failedBookings: {
        id: number;
        bookingCode: string;
        channel: string;
        kindLabel: string;
        guest: string | null;
        arrival: string | null;
        departure: string | null;
        error: string | null;
        receivedAt: string;
    }[];
    alerts: {
        id: number;
        eventLabel: string;
        eventTone: string;
        bookingId: string | null;
        detail: string | null;
        createdAt: string;
    }[];
    recentBookings: {
        id: number;
        bookingCode: string;
        channel: string;
        kindLabel: string;
        guest: string | null;
        arrival: string | null;
        departure: string | null;
        reservationReference: string | null;
        saved: boolean;
        receivedAt: string;
    }[];
    certification: {
        readyForStagingTest: boolean;
        stagingVerified: boolean;
        pendingReason: string | null;
        lastAriTaskId: string | null;
        items: {
            key: string;
            label: string;
            implemented: boolean;
            verifiedLocally: boolean;
            stagingStatus: string;
            evidence: string;
        }[];
    };
    preview: {
        rows: {
            roomType: string;
            ratePlan: string;
            support: string;
            supportLabel: string;
            detail: string | null;
        }[];
        blockedReason: string | null;
        roomTypeCount: number;
        ratePlanCount: number;
        skippedCount: number;
    };
};

export default function AdminPropertyChannels({
    status,
    otas,
    synced,
    failedBookings,
    alerts,
    recentBookings,
    certification,
    preview,
}: Props) {
    const { currentProperty, adminRequiresTwoFactor } = usePage().props;
    const locked = Boolean(adminRequiresTwoFactor);
    const propertyCode = currentProperty?.code ?? '';
    const primaryConnectionId =
        otas.find((o) => o.connectionId !== null)?.connectionId ?? null;
    const [busy, setBusy] = useState(false);

    function postAction(url: string) {
        setBusy(true);
        router.post(
            url,
            {},
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    return (
        <main className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Channels · ${currentProperty?.name ?? ''}`} />
            {propertyCode && (
                <div className="text-sm">
                    <Link
                        href={propertyShow(propertyCode)}
                        className="underline"
                    >
                        {currentProperty?.name} ({propertyCode})
                    </Link>
                </div>
            )}
            <PageHeader
                title="Channel manager"
                description="Channex structure sync, OTA connections, alerts, booking revisions and certification status."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusBadge
                            tone={
                                status.status === 'synced'
                                    ? 'success'
                                    : status.status === 'error'
                                      ? 'danger'
                                      : 'warning'
                            }
                        >
                            {status.statusLabel}
                        </StatusBadge>
                        {!locked && propertyCode && (
                            <>
                                <ConfirmButton
                                    size="sm"
                                    disabled={busy || !status.configured}
                                    title="Sync property structure to Channex?"
                                    description="Pushes eligible room types and rate plans to Channex."
                                    confirmLabel="Sync structure"
                                    onConfirm={() =>
                                        postAction(sync.url(propertyCode))
                                    }
                                >
                                    Sync structure
                                </ConfirmButton>
                                <ConfirmButton
                                    size="sm"
                                    variant="outline"
                                    disabled={
                                        busy || !status.externalPropertyId
                                    }
                                    title="Queue full availability and price refresh?"
                                    description="Queues a 500-day availability and rate refresh for Channex."
                                    confirmLabel="Full refresh"
                                    onConfirm={() =>
                                        postAction(
                                            fullRefresh.url(propertyCode),
                                        )
                                    }
                                >
                                    Full ARI refresh
                                </ConfirmButton>
                            </>
                        )}
                    </div>
                }
            />

            {!status.configured && (
                <p
                    className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                    role="status"
                >
                    Channex credentials are not configured in this environment.
                    Live sync actions are disabled.
                </p>
            )}

            <section className="grid gap-3 rounded-xl border p-5 sm:grid-cols-2 lg:grid-cols-4">
                <div className="text-sm">
                    <p className="text-muted-foreground">Waiting ARI changes</p>
                    <p className="mt-1 text-2xl font-semibold tabular-nums">
                        {status.waitingChanges}
                    </p>
                </div>
                <div className="text-sm">
                    <p className="text-muted-foreground">Structure synced</p>
                    <p className="mt-1 font-medium">
                        {status.structureSyncedAt ? (
                            <DateText value={status.structureSyncedAt} />
                        ) : (
                            'Never'
                        )}
                    </p>
                </div>
                <div className="text-sm">
                    <p className="text-muted-foreground">Last ARI push</p>
                    <p className="mt-1 font-medium">
                        {status.changesSentAt ? (
                            <DateText value={status.changesSentAt} />
                        ) : (
                            'Never'
                        )}
                    </p>
                </div>
                <div className="text-sm">
                    <p className="text-muted-foreground">Last full refresh</p>
                    <p className="mt-1 font-medium">
                        {status.fullSyncedAt ? (
                            <DateText value={status.fullSyncedAt} />
                        ) : (
                            'Never'
                        )}
                    </p>
                </div>
                {status.lastError && (
                    <p className="text-sm text-destructive sm:col-span-2 lg:col-span-4">
                        Last error: {status.lastError}
                    </p>
                )}
            </section>

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">OTA connections</h2>
                {!otas.length ? (
                    <EmptyState title="No OTA channels available" />
                ) : (
                    <div className="divide-y rounded-lg border">
                        {otas.map((ota) => (
                            <div
                                key={ota.otaChannelId}
                                className="flex flex-wrap items-center justify-between gap-3 p-3.5 text-sm"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium">{ota.name}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {ota.hotelId
                                            ? `Hotel ID: ${ota.hotelId} · `
                                            : ''}
                                        {ota.bookings30d} bookings (30d)
                                        {ota.note ? ` · ${ota.note}` : ''}
                                    </p>
                                    {ota.lastError && (
                                        <p className="text-xs text-destructive">
                                            {ota.lastError}
                                        </p>
                                    )}
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    {ota.statusLabel && (
                                        <StatusBadge
                                            tone={
                                                ota.status === 'active'
                                                    ? 'success'
                                                    : ota.status === 'paused'
                                                      ? 'warning'
                                                      : 'neutral'
                                            }
                                        >
                                            {ota.statusLabel}
                                        </StatusBadge>
                                    )}
                                    {!locked &&
                                        ota.canConnect &&
                                        propertyCode && (
                                            <Button asChild size="sm">
                                                <Link
                                                    href={connect({
                                                        property: propertyCode,
                                                        ota: ota.otaChannelId,
                                                    })}
                                                >
                                                    Connect
                                                </Link>
                                            </Button>
                                        )}
                                    {ota.connectionId && propertyCode && (
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link
                                                href={mapping({
                                                    property: propertyCode,
                                                    connection:
                                                        ota.connectionId,
                                                })}
                                            >
                                                Map rooms & rates
                                            </Link>
                                        </Button>
                                    )}
                                    {!locked &&
                                        ota.connectionId &&
                                        (ota.canActivate || ota.canResume) && (
                                            <ConfirmButton
                                                size="sm"
                                                disabled={busy}
                                                title={`Activate ${ota.name}?`}
                                                description="Starts live availability, pricing and booking sync for this connection."
                                                confirmLabel="Activate"
                                                onConfirm={() =>
                                                    postAction(
                                                        activate.url({
                                                            property:
                                                                propertyCode,
                                                            connection:
                                                                ota.connectionId!,
                                                        }),
                                                    )
                                                }
                                            >
                                                {ota.canResume
                                                    ? 'Resume'
                                                    : 'Activate'}
                                            </ConfirmButton>
                                        )}
                                    {!locked &&
                                        ota.connectionId &&
                                        ota.canPause && (
                                            <ConfirmButton
                                                size="sm"
                                                variant="outline"
                                                disabled={busy}
                                                title={`Pause ${ota.name}?`}
                                                description="Pauses live sync for this OTA connection."
                                                confirmLabel="Pause"
                                                onConfirm={() =>
                                                    postAction(
                                                        pause.url({
                                                            property:
                                                                propertyCode,
                                                            connection:
                                                                ota.connectionId!,
                                                        }),
                                                    )
                                                }
                                            >
                                                Pause
                                            </ConfirmButton>
                                        )}
                                    {!locked &&
                                        ota.connectionId &&
                                        ota.canImport && (
                                            <ConfirmButton
                                                size="sm"
                                                variant="secondary"
                                                disabled={busy}
                                                title={`Import future bookings from ${ota.name}?`}
                                                description="Pulls future bookings from Channex for this connection."
                                                confirmLabel="Import"
                                                onConfirm={() =>
                                                    postAction(
                                                        importBookings.url({
                                                            property:
                                                                propertyCode,
                                                            connection:
                                                                ota.connectionId!,
                                                        }),
                                                    )
                                                }
                                            >
                                                Import bookings
                                            </ConfirmButton>
                                        )}
                                    {!locked && ota.connectionId && (
                                        <ConfirmButton
                                            size="sm"
                                            variant="destructive"
                                            disabled={busy}
                                            title={`Disconnect ${ota.name}?`}
                                            description="Disconnects this OTA channel from the property."
                                            confirmLabel="Disconnect"
                                            onConfirm={() =>
                                                postAction(
                                                    disconnect.url({
                                                        property: propertyCode,
                                                        connection:
                                                            ota.connectionId!,
                                                    }),
                                                )
                                            }
                                        >
                                            Disconnect
                                        </ConfirmButton>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </section>

            {alerts.length > 0 && (
                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">
                        Open alerts ({alerts.length})
                    </h2>
                    <ul className="divide-y rounded-lg border">
                        {alerts.map((alert) => (
                            <li
                                key={alert.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-3.5 text-sm"
                            >
                                <div>
                                    <p className="font-medium">
                                        {alert.eventLabel}
                                        {alert.bookingId
                                            ? ` · ${alert.bookingId}`
                                            : ''}
                                    </p>
                                    {alert.detail && (
                                        <p className="text-xs text-muted-foreground">
                                            {alert.detail}
                                        </p>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        <DateText value={alert.createdAt} />
                                    </p>
                                </div>
                                {!locked && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() =>
                                            postAction(
                                                resolveAlert.url({
                                                    property: propertyCode,
                                                    alert: alert.id,
                                                }),
                                            )
                                        }
                                    >
                                        Resolve
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {failedBookings.length > 0 && (
                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">
                        Failed booking revisions ({failedBookings.length})
                    </h2>
                    <ul className="divide-y rounded-lg border">
                        {failedBookings.map((rev) => (
                            <li
                                key={rev.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-3.5 text-sm"
                            >
                                <div>
                                    <p className="font-medium">
                                        {rev.bookingCode} · {rev.channel} (
                                        {rev.kindLabel})
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {rev.guest ?? 'Unknown guest'} ·{' '}
                                        {rev.arrival ?? '—'} →{' '}
                                        {rev.departure ?? '—'}
                                    </p>
                                    {rev.error && (
                                        <p className="text-xs text-destructive">
                                            {rev.error}
                                        </p>
                                    )}
                                </div>
                                {!locked && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() =>
                                            postAction(
                                                retryRevision.url({
                                                    property: propertyCode,
                                                    revision: rev.id,
                                                }),
                                            )
                                        }
                                    >
                                        Retry
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <div className="grid gap-6 lg:grid-cols-2">
                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">
                        Synced room types & rate plans
                    </h2>
                    {!synced.length ? (
                        <EmptyState title="No synced structure yet" />
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {synced.map((rt) => (
                                <li
                                    key={rt.mappingId}
                                    className="grid gap-2 p-3.5"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <strong>{rt.name}</strong>
                                        {!locked &&
                                            primaryConnectionId !== null && (
                                                <ConfirmButton
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={busy}
                                                    title={`Remove ${rt.name} from Channex?`}
                                                    description="Removes this room type mapping from Channex."
                                                    confirmLabel="Remove"
                                                    onConfirm={() =>
                                                        postAction(
                                                            removeRoomType.url({
                                                                property:
                                                                    propertyCode,
                                                                connection:
                                                                    primaryConnectionId,
                                                                roomTypeMapping:
                                                                    rt.mappingId,
                                                            }),
                                                        )
                                                    }
                                                >
                                                    Remove room type
                                                </ConfirmButton>
                                            )}
                                    </div>
                                    <ul className="grid gap-1 pl-3 text-xs text-muted-foreground">
                                        {rt.ratePlans.map((rp) => (
                                            <li
                                                key={rp.id}
                                                className="flex items-center justify-between gap-2"
                                            >
                                                <span>{rp.name}</span>
                                                {!locked &&
                                                    primaryConnectionId !==
                                                        null && (
                                                        <ConfirmButton
                                                            size="sm"
                                                            variant="ghost"
                                                            disabled={busy}
                                                            title={`Remove ${rp.name} from Channex?`}
                                                            description="Removes this rate plan mapping from Channex."
                                                            confirmLabel="Remove"
                                                            onConfirm={() =>
                                                                postAction(
                                                                    removeRatePlan.url(
                                                                        {
                                                                            property:
                                                                                propertyCode,
                                                                            connection:
                                                                                primaryConnectionId,
                                                                            ratePlanMapping:
                                                                                rp.id,
                                                                        },
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            Remove
                                                        </ConfirmButton>
                                                    )}
                                            </li>
                                        ))}
                                    </ul>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">
                        Sync preview ({preview.roomTypeCount} room types,{' '}
                        {preview.ratePlanCount} rate plans,{' '}
                        {preview.skippedCount} skipped)
                    </h2>
                    {preview.blockedReason && (
                        <p className="text-sm text-destructive">
                            Blocked: {preview.blockedReason}
                        </p>
                    )}
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b bg-muted/40">
                                <tr>
                                    <th className="px-3 py-2">Room type</th>
                                    <th className="px-3 py-2">Rate plan</th>
                                    <th className="px-3 py-2">Support</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {preview.rows.map((row) => (
                                    <tr key={`${row.roomType}-${row.ratePlan}`}>
                                        <td className="px-3 py-2">
                                            {row.roomType}
                                        </td>
                                        <td className="px-3 py-2">
                                            {row.ratePlan}
                                        </td>
                                        <td className="px-3 py-2">
                                            <StatusBadge
                                                tone={
                                                    row.support === 'supported'
                                                        ? 'success'
                                                        : 'warning'
                                                }
                                            >
                                                {row.supportLabel}
                                            </StatusBadge>
                                            {row.detail && (
                                                <div className="mt-0.5 text-muted-foreground">
                                                    {row.detail}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">Recent channel bookings</h2>
                {!recentBookings.length ? (
                    <EmptyState title="No channel bookings received yet" />
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">OTA booking</th>
                                    <th className="px-4 py-2.5">Channel</th>
                                    <th className="px-4 py-2.5">Guest</th>
                                    <th className="px-4 py-2.5">Stay</th>
                                    <th className="px-4 py-2.5">Reservation</th>
                                    <th className="px-4 py-2.5">Received</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {recentBookings.map((b) => (
                                    <tr key={b.id}>
                                        <td className="px-4 py-2.5 font-mono text-xs">
                                            {b.bookingCode}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {b.channel} ({b.kindLabel})
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {b.guest ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {b.arrival ?? '—'} →{' '}
                                            {b.departure ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5 font-mono text-xs">
                                            {b.reservationReference ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5 text-muted-foreground">
                                            <DateText value={b.receivedAt} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <section className="grid gap-3 rounded-xl border p-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="font-semibold">
                        Channex certification checklist
                    </h2>
                    <StatusBadge
                        tone={
                            certification.stagingVerified
                                ? 'success'
                                : certification.readyForStagingTest
                                  ? 'warning'
                                  : 'neutral'
                        }
                    >
                        {certification.stagingVerified
                            ? 'Staging verified'
                            : certification.readyForStagingTest
                              ? 'Ready for staging'
                              : 'Pending setup'}
                    </StatusBadge>
                </div>
                {certification.pendingReason && (
                    <p className="text-sm text-muted-foreground">
                        {certification.pendingReason}
                    </p>
                )}
                <ul className="divide-y rounded-lg border text-sm">
                    {certification.items.map((item) => (
                        <li
                            key={item.key}
                            className="flex flex-wrap items-center justify-between gap-2 p-3"
                        >
                            <div>
                                <p className="font-medium">{item.label}</p>
                                <p className="text-xs text-muted-foreground">
                                    {item.evidence}
                                </p>
                            </div>
                            <StatusBadge
                                tone={
                                    item.stagingStatus === 'verified' ||
                                    item.stagingStatus === 'observed'
                                        ? 'success'
                                        : 'neutral'
                                }
                            >
                                {item.stagingStatus.replaceAll('_', ' ')}
                            </StatusBadge>
                        </li>
                    ))}
                </ul>
            </section>
        </main>
    );
}
