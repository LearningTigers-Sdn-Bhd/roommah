import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { bookings } from '@/routes/owner';

type StayRow = {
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
};

type Props = {
    stays: {
        data: StayRow[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    from: string;
    to: string;
    room: number | null;
    showAmounts: boolean;
};

export default function OwnerBookings({
    stays,
    from,
    to,
    room,
    showAmounts,
}: Props) {
    const { currentProperty, propertyCurrency } = usePage().props;
    const propertyCode = currentProperty?.code ?? '';
    const currency = propertyCurrency ?? 'MYR';
    const [fromDate, setFromDate] = useState(from);
    const [toDate, setToDate] = useState(to);

    function apply(e: React.FormEvent) {
        e.preventDefault();
        if (!propertyCode) return;
        const query: Record<string, string | number> = {
            from: fromDate,
            to: toDate,
        };
        if (room !== null) query.room = room;
        router.get(
            bookings.url(propertyCode, { query }),
            {},
            { preserveState: true },
        );
    }

    return (
        <main className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Unit bookings" />
            <PageHeader
                title="Unit bookings"
                description="Bookings in your owned units for the selected date range. Guest contact details are kept private."
            />

            <form
                onSubmit={apply}
                className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
            >
                <div className="grid gap-1">
                    <Label htmlFor="owner-from">From</Label>
                    <Input
                        id="owner-from"
                        type="date"
                        value={fromDate}
                        onChange={(e) => setFromDate(e.target.value)}
                    />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="owner-to">To</Label>
                    <Input
                        id="owner-to"
                        type="date"
                        value={toDate}
                        onChange={(e) => setToDate(e.target.value)}
                    />
                </div>
                <Button type="submit" variant="secondary">
                    Apply range
                </Button>
            </form>

            {!stays.data.length ? (
                <EmptyState
                    title="No bookings in this range"
                    description="Try selecting a wider date range."
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Unit</th>
                                <th className="px-4 py-3">Stay nights</th>
                                <th className="px-4 py-3">Nights</th>
                                <th className="px-4 py-3">Guests</th>
                                <th className="px-4 py-3">Source</th>
                                <th className="px-4 py-3">Status</th>
                                {showAmounts && (
                                    <th className="px-4 py-3 text-right">
                                        Amount
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {stays.data.map((stay, idx) => (
                                <tr
                                    key={`${stay.roomNumber}-${stay.firstNight}-${idx}`}
                                >
                                    <td className="px-4 py-3 font-medium">
                                        {stay.roomNumber}
                                        <div className="text-xs text-muted-foreground">
                                            {stay.roomTypeName}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-xs">
                                        <DateText value={stay.firstNight} /> →{' '}
                                        <DateText value={stay.lastNight} />
                                    </td>
                                    <td className="px-4 py-3 tabular-nums">
                                        {stay.nights}
                                    </td>
                                    <td className="px-4 py-3">{stay.guests}</td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {stay.source ?? '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusBadge tone="neutral">
                                            {stay.statusLabel}
                                        </StatusBadge>
                                    </td>
                                    {showAmounts && (
                                        <td className="px-4 py-3 text-right font-medium">
                                            {stay.amount !== null ? (
                                                <MoneyText
                                                    amount={stay.amount}
                                                    currency={currency}
                                                    decimals={2}
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <nav
                aria-label="Owner bookings pagination"
                className="flex flex-wrap items-center justify-between gap-3 text-sm"
            >
                {stays.prev_page_url ? (
                    <Link className="underline" href={stays.prev_page_url}>
                        Previous
                    </Link>
                ) : (
                    <span />
                )}
                <span className="text-muted-foreground">
                    Page {stays.current_page} of {stays.last_page} ·{' '}
                    {stays.total} stays
                </span>
                {stays.next_page_url ? (
                    <Link className="underline" href={stays.next_page_url}>
                        Next
                    </Link>
                ) : (
                    <span />
                )}
            </nav>
        </main>
    );
}
