import { ChannelReadiness } from '@/features/admin/ota-checklist';
import { PropertyShell } from '@/features/admin/property-shell';
import { Link, router, usePage, usePoll } from '@inertiajs/react';

import { useState } from 'react';

import {
    Cable,
    BedDouble,
    CalendarDays,
    TriangleAlert,
    ArrowUpRight,
    ArrowRight,
    RefreshCw,
} from 'lucide-react';
import { OfficeTabs } from '@/components/app/office-tabs';
import { otaChecklist } from '@/routes/admin/properties';
import { Progress } from '@/components/ui/progress';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';

import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';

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
    propertyNav: { code: string };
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
    propertyNav,
    status,
    otas,
    synced,
    failedBookings,
    alerts,
    recentBookings,
    certification,
    preview,
}: Props) {
    const {
        url,
        props: { adminRequiresTwoFactor },
    } = usePage();
    const locked = Boolean(adminRequiresTwoFactor);
    const propertyCode = propertyNav.code;
    const views = [
        { key: 'sites', label: 'Connections', icon: Cable },
        { key: 'rooms', label: 'Rooms & rates', icon: BedDouble },
        {
            key: 'alerts',
            label: 'Issues',
            icon: TriangleAlert,
            count: alerts.length + failedBookings.length,
            attention: true,
        },
        { key: 'bookings', label: 'Bookings', icon: CalendarDays },
    ];
    const selected = new URL(url, 'http://localhost').searchParams.get('view');
    const view = views.find((v) => v.key === selected)?.key ?? 'sites';
    function openView(key: string, replace = false) {
        const next = new URL(url, window.location.origin);
        if (key === 'sites') next.searchParams.delete('view');
        else next.searchParams.set('view', key);
        const options = {
            url: next.pathname + next.search,
            preserveState: true,
            preserveScroll: true,
        };
        if (replace) router.replace(options);
        else if (view !== key) router.push(options);
    }
    const running = ['queued', 'running'].includes(status.syncState);
    const ready =
        !preview.blockedReason &&
        preview.roomTypeCount > 0 &&
        preview.ratePlanCount > 0;
    const canConnect = status.configured && !!status.externalPropertyId;
    const connected = otas.filter((o) => o.connectionId !== null);
    const active = connected.filter((o) => o.status === 'active').length;
    const rank = (o: Props['otas'][number]) =>
        o.connectionId !== null ? 0 : o.canConnect ? 1 : 2;
    const sites = [...otas].sort((a, b) => rank(a) - rank(b));
    const problem =
        status.syncState === 'failed'
            ? status.syncMessage ||
              status.lastError ||
              'Sync failed. Check the rooms and rates before trying again.'
            : status.lastError;
    const nextStep = !status.configured
        ? 'Channex access needed'
        : running
          ? 'Sending rooms and rates'
          : problem
            ? 'Sync needs attention'
            : !ready
              ? 'Check your rooms and rates'
              : !status.structureSyncedAt
                ? 'Send rooms and rates to Channex'
                : !connected.length
                  ? 'Choose a booking site'
                  : !active
                    ? 'Finish setting up a booking site'
                    : active === 1
                      ? '1 booking site is live'
                      : active + ' booking sites are live';

    const help = !status.configured
        ? 'Channex shares prices and availability with booking sites. Ask the platform team to enable it for Roommah.'
        : running
          ? 'You can leave this page while the sync runs.'
          : problem ||
            preview.blockedReason ||
            (!ready
                ? 'Add a room type and a rate plan before syncing.'
                : !status.structureSyncedAt
                  ? 'Review the room types and rate plans before sending them to Channex.'
                  : !connected.length
                    ? view === 'rooms'
                        ? 'Go to Connections to link your first booking site.'
                        : 'Choose Connect beside a booking site, then match its rooms and rates to Roommah.'
                    : !active
                      ? 'Match the rooms and rates, then activate the connection to start sharing availability.'
                      : 'Active sites share rates, availability and reservations with Roommah.');

    const primaryConnectionId =
        otas.find((o) => o.connectionId !== null)?.connectionId ?? null;
    const [busy, setBusy] = useState(false);

    function postAction(url: string) {
        setBusy(true);
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    if (view !== 'sites' && !page.url.includes('view='))
                        openView(view, true);
                },
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <PropertyShell tab="channels">
            <div className="flex flex-wrap items-center gap-3">
                <OfficeTabs
                    variant="segmented"
                    label="Channel views"
                    className="@max-xl:grid @max-xl:w-full @max-xl:grid-cols-2"
                    itemClassName="justify-center"
                    items={views.map((v) => ({
                        ...v,
                        active: v.key === view,
                        onSelect: () => openView(v.key),
                    }))}
                />
                <Button
                    asChild
                    size="sm"
                    variant="ghost"
                    className="ml-auto text-primary @max-2xl:hidden"
                >
                    <Link href={otaChecklist(propertyCode)}>
                        View OTA accounts <ArrowUpRight />
                    </Link>
                </Button>
            </div>
            {(view === 'sites' || view === 'rooms') && (
                <>
                    <section className="min-w-0 rounded-xl border text-sm">
                        <div className="flex flex-wrap items-center gap-3 p-4">
                            <div className="min-w-0 flex-1 basis-64">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-base font-semibold">
                                        {nextStep}
                                    </h2>
                                    {status.configured && (
                                        <StatusBadge
                                            tone={
                                                running
                                                    ? 'neutral'
                                                    : problem
                                                      ? 'danger'
                                                      : status.structureSyncedAt
                                                        ? 'success'
                                                        : 'warning'
                                            }
                                        >
                                            {running
                                                ? 'Syncing'
                                                : status.statusLabel}
                                        </StatusBadge>
                                    )}
                                </div>
                                <p className="mt-1 max-w-3xl wrap-anywhere text-muted-foreground">
                                    {help}
                                </p>
                                {running && (
                                    <SyncProgress
                                        done={status.syncDone}
                                        total={status.syncTotal}
                                    />
                                )}
                                {status.syncWaiting && !running && (
                                    <p className="mt-1">
                                        Room changes are waiting to sync
                                        automatically.
                                    </p>
                                )}
                            </div>
                            <div className="ml-auto flex flex-wrap justify-end gap-2">
                                {view === 'sites' && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => openView('rooms')}
                                    >
                                        Review rooms & rates <ArrowRight />
                                    </Button>
                                )}
                                {!locked &&
                                    status.configured &&
                                    view === 'rooms' &&
                                    status.externalPropertyId && (
                                        <ConfirmButton
                                            size="sm"
                                            variant="outline"
                                            disabled={busy || running}
                                            title="Refresh prices and availability?"
                                            description="Send the next 500 days of prices and availability to Channex."
                                            confirmLabel="Refresh"
                                            onConfirm={() =>
                                                postAction(
                                                    fullRefresh.url(
                                                        propertyCode,
                                                    ),
                                                )
                                            }
                                        >
                                            Refresh prices & availability
                                        </ConfirmButton>
                                    )}
                                {!locked &&
                                    status.configured &&
                                    ready &&
                                    (view === 'rooms' ||
                                        !status.structureSyncedAt) && (
                                        <ConfirmButton
                                            size="sm"
                                            disabled={busy || running}
                                            title="Send rooms and rates to Channex?"
                                            description={`Send ${preview.roomTypeCount} room types and ${preview.ratePlanCount} rate plans. ${preview.skippedCount} skipped. This does not activate a booking site.`}
                                            confirmLabel="Sync now"
                                            onConfirm={() =>
                                                postAction(
                                                    sync.url(propertyCode),
                                                )
                                            }
                                        >
                                            <RefreshCw
                                                className={
                                                    running
                                                        ? 'motion-safe:animate-spin'
                                                        : ''
                                                }
                                            />
                                            Sync rooms & rates
                                        </ConfirmButton>
                                    )}
                            </div>
                        </div>
                        {view === 'sites' && (
                            <ChannelReadiness
                                configured={status.configured}
                                ready={ready}
                                synced={!!status.structureSyncedAt}
                                connected={!!connected.length}
                            />
                        )}
                    </section>
                </>
            )}
            {view === 'sites' && (
                <>
                    <section className="grid min-w-0 gap-2">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                Booking site connections
                            </h2>
                            <span className="text-xs text-muted-foreground">
                                {active} live · {connected.length} connected
                            </span>
                        </div>
                        {!sites.length ? (
                            <EmptyState title="No booking sites available" />
                        ) : (
                            <div className="divide-y rounded-xl border">
                                {sites.map((ota) => (
                                    <div
                                        key={ota.otaChannelId}
                                        className="flex flex-wrap items-center gap-3 px-4 py-3 text-sm"
                                    >
                                        <span
                                            aria-hidden
                                            className="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/5 font-semibold text-primary"
                                        >
                                            {ota.name.slice(0, 1).toUpperCase()}
                                        </span>
                                        <div className="min-w-0 flex-1 basis-24 wrap-anywhere">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="font-medium">
                                                    {ota.name}
                                                </h3>

                                                {ota.statusLabel && (
                                                    <StatusBadge
                                                        tone={
                                                            ota.status ===
                                                            'active'
                                                                ? 'success'
                                                                : ota.status ===
                                                                    'paused'
                                                                  ? 'warning'
                                                                  : 'neutral'
                                                        }
                                                    >
                                                        {ota.statusLabel}
                                                    </StatusBadge>
                                                )}
                                            </div>
                                            {ota.connectionId !== null ? (
                                                <p className="text-xs text-muted-foreground">
                                                    {ota.hotelId &&
                                                        'Property ID ' +
                                                            ota.hotelId +
                                                            ' · '}
                                                    {ota.bookings30d} booking
                                                    updates in 30 days
                                                </p>
                                            ) : (
                                                !ota.canConnect && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {ota.note ||
                                                            'Connection unavailable in Roommah'}
                                                    </p>
                                                )
                                            )}
                                            {ota.lastError && (
                                                <p className="text-xs text-destructive">
                                                    {ota.lastError}
                                                </p>
                                            )}
                                        </div>

                                        <div className="ml-auto flex flex-wrap items-center justify-end gap-2">
                                            {ota.canConnect && !canConnect && (
                                                <span className="text-xs text-muted-foreground">
                                                    Available after sync
                                                </span>
                                            )}
                                            {!locked &&
                                                canConnect &&
                                                ota.canConnect &&
                                                propertyCode && (
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={connect({
                                                                property:
                                                                    propertyCode,
                                                                ota: ota.otaChannelId,
                                                            })}
                                                        >
                                                            Connect
                                                        </Link>
                                                    </Button>
                                                )}
                                            {ota.connectionId &&
                                                propertyCode && (
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={mapping({
                                                                property:
                                                                    propertyCode,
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
                                                (ota.canActivate ||
                                                    ota.canResume) && (
                                                    <ConfirmButton
                                                        size="sm"
                                                        disabled={busy}
                                                        title={`${ota.canResume ? 'Resume' : 'Activate'} ${ota.name}?`}
                                                        description="Starts live availability, pricing and booking sync for this connection."
                                                        confirmLabel={
                                                            ota.canResume
                                                                ? 'Resume'
                                                                : 'Activate'
                                                        }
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
                                                        description="Pauses live sync for this booking site."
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
                                                                importBookings.url(
                                                                    {
                                                                        property:
                                                                            propertyCode,
                                                                        connection:
                                                                            ota.connectionId!,
                                                                    },
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        Import bookings
                                                    </ConfirmButton>
                                                )}
                                            {!locked && ota.connectionId && (
                                                <ConfirmButton
                                                    size="sm"
                                                    variant="ghost"
                                                    className="text-destructive hover:text-destructive"
                                                    disabled={busy}
                                                    title={`Disconnect ${ota.name}?`}
                                                    description="Disconnects this booking site from the property."
                                                    confirmLabel="Disconnect"
                                                    onConfirm={() =>
                                                        postAction(
                                                            disconnect.url({
                                                                property:
                                                                    propertyCode,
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
                </>
            )}
            {view === 'alerts' && (
                <>
                    {!alerts.length && !failedBookings.length && (
                        <EmptyState
                            title="No open issues"
                            description="Channel alerts and booking updates that need another attempt will appear here."
                        />
                    )}
                    {alerts.length > 0 && (
                        <section className="grid min-w-0 content-start gap-3 text-sm">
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
                                                <DateText
                                                    value={alert.createdAt}
                                                />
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
                                                            property:
                                                                propertyCode,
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
                        <section className="grid min-w-0 content-start gap-3 text-sm">
                            <h2 className="font-semibold">
                                Booking updates to retry (
                                {failedBookings.length})
                            </h2>
                            <ul className="divide-y rounded-lg border">
                                {failedBookings.map((rev) => (
                                    <li
                                        key={rev.id}
                                        className="flex flex-wrap items-center justify-between gap-3 p-3.5 text-sm"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {rev.bookingCode} ·{' '}
                                                {rev.channel} ({rev.kindLabel})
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
                                                            property:
                                                                propertyCode,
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
                </>
            )}
            {view === 'rooms' && (
                <>
                    {(status.structureSyncedAt ||
                        status.changesSentAt ||
                        status.fullSyncedAt ||
                        status.waitingChanges > 0) && (
                        <section className="grid gap-3 rounded-xl border p-5 sm:grid-cols-2 lg:grid-cols-4">
                            <div className="text-sm">
                                <p className="text-muted-foreground">
                                    Pending updates
                                </p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">
                                    {status.waitingChanges}
                                </p>
                            </div>
                            <div className="text-sm">
                                <p className="text-muted-foreground">
                                    Rooms and rates sent
                                </p>
                                <p className="mt-1 font-medium">
                                    {status.structureSyncedAt ? (
                                        <DateText
                                            value={status.structureSyncedAt}
                                        />
                                    ) : (
                                        'Never'
                                    )}
                                </p>
                            </div>
                            <div className="text-sm">
                                <p className="text-muted-foreground">
                                    Prices and availability sent
                                </p>
                                <p className="mt-1 font-medium">
                                    {status.changesSentAt ? (
                                        <DateText
                                            value={status.changesSentAt}
                                        />
                                    ) : (
                                        'Never'
                                    )}
                                </p>
                            </div>
                            <div className="text-sm">
                                <p className="text-muted-foreground">
                                    Last full refresh
                                </p>
                                <p className="mt-1 font-medium">
                                    {status.fullSyncedAt ? (
                                        <DateText value={status.fullSyncedAt} />
                                    ) : (
                                        'Never'
                                    )}
                                </p>
                            </div>
                            {status.lastError && !status.configured && (
                                <p className="text-sm text-destructive sm:col-span-2 lg:col-span-4">
                                    Last error: {status.lastError}
                                </p>
                            )}
                        </section>
                    )}
                    <div
                        className={
                            synced.length
                                ? 'grid gap-6 @4xl:grid-cols-2'
                                : 'grid min-w-0'
                        }
                    >
                        <RoomPreview preview={preview} />
                        {synced.length > 0 && (
                            <section className="grid min-w-0 content-start gap-3 text-sm">
                                <h2 className="font-semibold">
                                    Already on Channex
                                </h2>
                                {!synced.length ? (
                                    <EmptyState title="No rooms or rates sent yet" />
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
                                                        primaryConnectionId !==
                                                            null && (
                                                            <ConfirmButton
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={busy}
                                                                title={`Remove ${rt.name} from Channex?`}
                                                                description="Removes this room type mapping from Channex."
                                                                confirmLabel="Remove"
                                                                onConfirm={() =>
                                                                    postAction(
                                                                        removeRoomType.url(
                                                                            {
                                                                                property:
                                                                                    propertyCode,
                                                                                connection:
                                                                                    primaryConnectionId,
                                                                                roomTypeMapping:
                                                                                    rt.mappingId,
                                                                            },
                                                                        ),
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
                                                            <span>
                                                                {rp.name}
                                                            </span>
                                                            {!locked &&
                                                                primaryConnectionId !==
                                                                    null && (
                                                                    <ConfirmButton
                                                                        size="sm"
                                                                        variant="ghost"
                                                                        disabled={
                                                                            busy
                                                                        }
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
                        )}
                    </div>
                    <TechnicalChecks certification={certification} />
                </>
            )}
            {view === 'bookings' && (
                <RecentBookings recentBookings={recentBookings} />
            )}
        </PropertyShell>
    );
}

function SyncProgress({ done, total }: { done: number; total: number }) {
    usePoll(4000, {
        only: [
            'status',
            'otas',
            'preview',
            'synced',
            'alerts',
            'failedBookings',
        ],
    });
    return (
        <div role="status" className="mt-2 max-w-md text-xs">
            {total > 0 ? (
                <>
                    <Progress
                        aria-label="Sync progress"
                        value={Math.min(100, (done / total) * 100)}
                    />
                    {done} of {total} steps complete
                </>
            ) : (
                'Waiting for sync to start…'
            )}
        </div>
    );
}

function RecentBookings({ recentBookings }: Pick<Props, 'recentBookings'>) {
    return (
        <section className="grid min-w-0 content-start gap-3 text-sm">
            <h2 className="font-semibold">
                Recent bookings from connected sites
            </h2>
            {!recentBookings.length ? (
                <EmptyState
                    title="No bookings received yet"
                    description="Reservations from active booking sites will appear here."
                />
            ) : (
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-2.5">Booking ID</th>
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
    );
}
function TechnicalChecks({ certification }: Pick<Props, 'certification'>) {
    return (
        <details className="rounded-xl border p-4">
            <summary className="cursor-pointer font-medium">
                Technical checks
            </summary>
            <div className="mt-4 grid gap-3">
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
            </div>
        </details>
    );
}
function RoomPreview({ preview }: Pick<Props, 'preview'>) {
    return (
        <section className="grid min-w-0 content-start gap-3 text-sm">
            <h2 className="font-semibold">
                Sync preview ({preview.roomTypeCount} room types,{' '}
                {preview.ratePlanCount} rate plans, {preview.skippedCount}{' '}
                skipped)
            </h2>
            {preview.blockedReason && (
                <p className="text-sm text-destructive">
                    Blocked: {preview.blockedReason}
                </p>
            )}

            {!preview.rows.length ? (
                <EmptyState
                    title="No room and rate combinations yet"
                    description="Add a room type and a rate plan in the property settings."
                />
            ) : (
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40">
                            <tr>
                                <th className="px-3 py-2">Room type</th>
                                <th className="px-3 py-2">Rate plan</th>
                                <th className="px-3 py-2">Eligibility</th>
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
                                                row.support === 'full'
                                                    ? 'success'
                                                    : 'warning'
                                            }
                                        >
                                            {row.support === 'full'
                                                ? 'Ready to send'
                                                : row.support === 'flattened'
                                                  ? 'Simplified'
                                                  : row.supportLabel}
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
            )}
        </section>
    );
}
