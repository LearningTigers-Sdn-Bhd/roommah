import { Head, Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { bookings, calendar, statements, summary } from '@/routes/owner';

type Props = {
    propertyName: string;
    propertyCode: string;
    ownerName: string;
    units: {
        roomId: number;
        roomNumber: string;
        roomTypeName: string;
        since: string;
        until: string | null;
        current: boolean;
    }[];
    stats: {
        nightsBookedThisMonth: number;
        occupancyPercentThisMonth: number | null;
        arrivalsNext7Days: number;
        amountThisMonth: string | null;
    };
    nightlyBookings: { date: string; booked: number }[];
    upcoming: {
        roomNumber: string;
        roomTypeName: string;
        firstNight: string;
        lastNight: string;
        nights: number;
        guests: string;
        status: string;
        statusLabel: string;
        source: string | null;
        amount: string | null;
    }[];
    showAmounts: boolean;
    currency: string;
};

export default function OwnerShow({
    propertyName,
    propertyCode,
    ownerName,
    units,
    stats,
    nightlyBookings,
    upcoming,
    showAmounts,
    currency,
}: Props) {
    return (
        <main className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`${propertyName} · Owner portal`} />
            <PageHeader
                title={propertyName}
                description={`Welcome, ${ownerName} · Read-only owner overview`}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <Link href={calendar(propertyCode)}>Calendar</Link>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <Link href={bookings(propertyCode)}>Bookings</Link>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <Link href={summary(propertyCode)}>Summary</Link>
                        </Button>
                        <Button asChild size="sm">
                            <Link href={statements(propertyCode)}>
                                Statements
                            </Link>
                        </Button>
                    </div>
                }
            />

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">
                        Nights booked (this month)
                    </p>
                    <p className="mt-1 text-2xl font-semibold tabular-nums">
                        {stats.nightsBookedThisMonth}
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">Occupancy</p>
                    <p className="mt-1 text-2xl font-semibold tabular-nums">
                        {stats.occupancyPercentThisMonth !== null
                            ? `${stats.occupancyPercentThisMonth}%`
                            : '—'}
                    </p>
                </div>
                <div className="rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground">
                        Arrivals (next 7 days)
                    </p>
                    <p className="mt-1 text-2xl font-semibold tabular-nums">
                        {stats.arrivalsNext7Days}
                    </p>
                </div>
                {showAmounts && (
                    <div className="rounded-xl border p-4 text-sm">
                        <p className="text-muted-foreground">
                            Room revenue (this month)
                        </p>
                        <p className="mt-1 text-2xl font-semibold">
                            {stats.amountThisMonth !== null ? (
                                <MoneyText
                                    amount={stats.amountThisMonth}
                                    currency={currency}
                                    decimals={2}
                                />
                            ) : (
                                '—'
                            )}
                        </p>
                    </div>
                )}
            </div>

            <div className="grid gap-6 lg:grid-cols-2">
                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Your units</h2>
                    {!units.length ? (
                        <EmptyState title="No units linked yet" />
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {units.map((u) => (
                                <li
                                    key={`${u.roomId}-${u.since}`}
                                    className="flex flex-wrap items-center justify-between gap-2 p-3"
                                >
                                    <div>
                                        <p className="font-medium">
                                            Unit {u.roomNumber} ·{' '}
                                            {u.roomTypeName}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Effective{' '}
                                            <DateText value={u.since} />
                                            {u.until ? (
                                                <>
                                                    {' '}
                                                    to{' '}
                                                    <DateText value={u.until} />
                                                </>
                                            ) : (
                                                ' onwards'
                                            )}
                                        </p>
                                    </div>
                                    <StatusBadge
                                        tone={u.current ? 'success' : 'neutral'}
                                    >
                                        {u.current ? 'Active' : 'Past / future'}
                                    </StatusBadge>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Upcoming stays</h2>
                    {!upcoming.length ? (
                        <EmptyState title="No upcoming stays" />
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {upcoming.map((stay, idx) => (
                                <li
                                    key={`${stay.roomNumber}-${stay.firstNight}-${idx}`}
                                    className="flex flex-wrap items-center justify-between gap-2 p-3"
                                >
                                    <div>
                                        <p className="font-medium">
                                            Unit {stay.roomNumber} ·{' '}
                                            {stay.nights}{' '}
                                            {stay.nights === 1
                                                ? 'night'
                                                : 'nights'}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            <DateText value={stay.firstNight} />{' '}
                                            →{' '}
                                            <DateText value={stay.lastNight} />{' '}
                                            · {stay.guests}
                                            {stay.source
                                                ? ` · ${stay.source}`
                                                : ''}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {showAmounts &&
                                            stay.amount !== null && (
                                                <MoneyText
                                                    amount={stay.amount}
                                                    currency={currency}
                                                    decimals={2}
                                                />
                                            )}
                                        <StatusBadge tone="neutral">
                                            {stay.statusLabel}
                                        </StatusBadge>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            {nightlyBookings.length > 0 && (
                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="font-semibold">
                        Rooms booked per night (current month)
                    </h2>
                    <div className="flex items-end gap-1 overflow-x-auto pt-4">
                        {nightlyBookings.map((n) => (
                            <div
                                key={n.date}
                                className="flex min-w-6 flex-1 flex-col items-center gap-1 text-[10px] text-muted-foreground"
                                title={`${n.date}: ${n.booked} booked`}
                            >
                                <span className="font-medium text-foreground tabular-nums">
                                    {n.booked}
                                </span>
                                <div
                                    className="w-full rounded-t bg-primary/80"
                                    style={{
                                        height: `${Math.max(4, n.booked * 18)}px`,
                                    }}
                                />
                                <span>{n.date.slice(8)}</span>
                            </div>
                        ))}
                    </div>
                </section>
            )}
        </main>
    );
}
