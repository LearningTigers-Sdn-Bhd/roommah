import { Head, Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { show as reservationShow } from '@/routes/reservations';

type Props = {
    propertyCode: string;
    channels: {
        otaChannelId: number;
        name: string;
        status: string;
        statusLabel: string;
        since: string | null;
        bookings30d: number;
    }[];
    capabilities: {
        roomType: string;
        ratePlan: string;
        support: string;
        supportLabel: string;
        detail: string | null;
    }[];
    recentBookings: {
        id: number;
        bookingCode: string;
        channel: string;
        kindLabel: string;
        guest: string | null;
        arrival: string | null;
        departure: string | null;
        rooms: number;
        reservationId: number;
        reservationReference: string;
    }[];
};

export default function PropertyChannelsIndex({
    propertyCode,
    channels,
    capabilities,
    recentBookings,
}: Props) {
    return (
        <main className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Channels" />
            <PageHeader
                title="Connected channels"
                description="Read-only overview of active OTA connections, room/rate sync eligibility and recent channel reservations. Contact platform support to change channel mappings."
            />

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">OTA connections</h2>
                {!channels.length ? (
                    <EmptyState
                        title="No channels connected yet"
                        description="Platform administrators connect and map your OTA channels."
                    />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {channels.map((channel) => (
                            <div
                                key={channel.otaChannelId}
                                className="grid gap-2 rounded-lg border p-4 text-sm"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <strong>{channel.name}</strong>
                                    <StatusBadge
                                        tone={
                                            channel.status === 'live'
                                                ? 'success'
                                                : channel.status === 'paused'
                                                  ? 'warning'
                                                  : 'neutral'
                                        }
                                    >
                                        {channel.statusLabel}
                                    </StatusBadge>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    {channel.bookings30d} bookings in the last
                                    30 days
                                </p>
                                {channel.since && (
                                    <p className="text-xs text-muted-foreground">
                                        Live since{' '}
                                        <DateText value={channel.since} />
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </section>

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">Recent channel bookings</h2>
                {!recentBookings.length ? (
                    <EmptyState title="No channel bookings yet" />
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">Reservation</th>
                                    <th className="px-4 py-2.5">Channel</th>
                                    <th className="px-4 py-2.5">OTA ref</th>
                                    <th className="px-4 py-2.5">Guest</th>
                                    <th className="px-4 py-2.5">Stay</th>
                                    <th className="px-4 py-2.5">Rooms</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {recentBookings.map((b) => (
                                    <tr key={b.id}>
                                        <td className="px-4 py-2.5 font-mono text-xs">
                                            <Link
                                                href={reservationShow({
                                                    property: propertyCode,
                                                    reservation:
                                                        b.reservationId,
                                                })}
                                                className="font-semibold underline"
                                            >
                                                {b.reservationReference}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {b.channel} ({b.kindLabel})
                                        </td>
                                        <td className="px-4 py-2.5 font-mono text-xs">
                                            {b.bookingCode}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {b.guest ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {b.arrival ?? '—'} →{' '}
                                            {b.departure ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5 tabular-nums">
                                            {b.rooms}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">Room & rate sync eligibility</h2>
                {!capabilities.length ? (
                    <EmptyState title="No room types or rate plans configured" />
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">Room type</th>
                                    <th className="px-4 py-2.5">Rate plan</th>
                                    <th className="px-4 py-2.5">Status</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {capabilities.map((cap) => (
                                    <tr key={`${cap.roomType}-${cap.ratePlan}`}>
                                        <td className="px-4 py-2.5">
                                            {cap.roomType}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            {cap.ratePlan}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <StatusBadge
                                                tone={
                                                    cap.support === 'supported'
                                                        ? 'success'
                                                        : 'warning'
                                                }
                                            >
                                                {cap.supportLabel}
                                            </StatusBadge>
                                            {cap.detail && (
                                                <div className="mt-0.5 text-xs text-muted-foreground">
                                                    {cap.detail}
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
        </main>
    );
}
