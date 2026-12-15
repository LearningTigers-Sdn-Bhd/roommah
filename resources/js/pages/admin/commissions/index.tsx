import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/admin/commissions';
import { index as vouchersIndex } from '@/routes/admin/commissions/vouchers';

type Amounts = {
    currency: string;
    value: string;
    outstanding: string;
    commissions: { booking_engine: string; channel_manager: string };
};

type BookingRow = {
    reservationId: number;
    propertyId: number;
    propertyName: string;
    bookingReference: string;
    sourceName: string;
    bookedAt: string;
    checkIn: string | null;
    checkOut: string | null;
    guestName: string;
    amounts: Amounts;
};

type Card = {
    currency: string;
    cashLiability: string;
    immediatePayable: string;
    payableOn: string;
    owedToRoommah: string;
    propertiesOwing: number;
};

type Props = {
    bookings: {
        data: BookingRow[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    bookingTotals: Amounts[];
    cards: Card[];
    properties: { value: string; label: string }[];
};

export default function AdminCommissionsIndex({
    bookings,
    bookingTotals,
    cards,
    properties,
}: Props) {
    const { url, props } = usePage();
    const query = new URLSearchParams(url.split('?')[1]);
    const [period, setPeriod] = useState(
        query.get('filter[period]') || 'month',
    );
    const [date, setDate] = useState(query.get('filter[date]') ?? '');
    const [service, setService] = useState(query.get('filter[service]') ?? '');
    const [property, setProperty] = useState(
        query.get('filter[property]') ?? '',
    );
    const [search, setSearch] = useState(query.get('filter[search]') ?? '');

    function applyFilters(e: React.FormEvent) {
        e.preventDefault();
        const filter: Record<string, string> = {};
        if (period) filter.period = period;
        if (date) filter.date = date;
        if (service) filter.service = service;
        if (property) filter.property = property;
        if (search.trim()) filter.search = search.trim();
        router.get(index.url(), { filter }, { preserveState: true });
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Commissions" />
            <PageHeader
                title="Commissions overview"
                description="Platform cash liability, upcoming payouts and booking commission ledger grouped by currency."
                actions={
                    <Button asChild variant="outline">
                        <Link href={vouchersIndex()}>Payout vouchers</Link>
                    </Button>
                }
            />

            {cards.length > 0 && (
                <section className="grid gap-4">
                    {cards.map((card) => (
                        <div
                            key={card.currency}
                            className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Cash liability ({card.currency})
                                </p>
                                <p className="mt-1 text-xl font-semibold">
                                    <MoneyText
                                        amount={card.cashLiability}
                                        currency={card.currency}
                                        decimals={2}
                                    />
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Next payout (
                                    <DateText value={card.payableOn} />)
                                </p>
                                <p className="mt-1 text-xl font-semibold">
                                    <MoneyText
                                        amount={card.immediatePayable}
                                        currency={card.currency}
                                        decimals={2}
                                    />
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Owed to Roommah
                                </p>
                                <p className="mt-1 text-xl font-semibold">
                                    <MoneyText
                                        amount={card.owedToRoommah}
                                        currency={card.currency}
                                        decimals={2}
                                    />
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Properties owing
                                </p>
                                <p className="mt-1 text-xl font-semibold tabular-nums">
                                    {card.propertiesOwing}
                                </p>
                            </div>
                        </div>
                    ))}
                </section>
            )}

            <form
                onSubmit={applyFilters}
                className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-6"
            >
                <select
                    aria-label="Period"
                    className="rounded-md border bg-background px-3 py-2 text-sm"
                    value={period}
                    onChange={(e) => setPeriod(e.target.value)}
                >
                    <option value="day">Day</option>
                    <option value="week">Week</option>
                    <option value="month">Month</option>
                    <option value="quarter">Quarter</option>
                    <option value="year">Year</option>
                </select>
                <Input
                    type="date"
                    aria-label="Reference date"
                    value={date}
                    onChange={(e) => setDate(e.target.value)}
                />
                <select
                    aria-label="Service"
                    className="rounded-md border bg-background px-3 py-2 text-sm"
                    value={service}
                    onChange={(e) => setService(e.target.value)}
                >
                    <option value="">All services</option>
                    <option value="booking_engine">Booking Engine</option>
                    <option value="channel_manager">Channel Manager</option>
                </select>
                <select
                    aria-label="Property"
                    className="rounded-md border bg-background px-3 py-2 text-sm"
                    value={property}
                    onChange={(e) => setProperty(e.target.value)}
                >
                    <option value="">All properties</option>
                    {properties.map((p) => (
                        <option key={p.value} value={p.value}>
                            {p.label}
                        </option>
                    ))}
                </select>
                <Input
                    type="search"
                    aria-label="Search booking or guest"
                    placeholder="Reference or guest"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <div className="flex gap-2">
                    <Button
                        type="submit"
                        variant="secondary"
                        className="flex-1"
                    >
                        Filter
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => {
                            setPeriod('month');
                            setDate('');
                            setService('');
                            setProperty('');
                            setSearch('');
                            router.get(index.url());
                        }}
                    >
                        Reset
                    </Button>
                </div>
                <InputError
                    role="alert"
                    className="sm:col-span-2 lg:col-span-6"
                    message={Object.values(props.errors)[0]}
                />
            </form>

            {bookingTotals.length > 0 && (
                <section className="grid gap-2 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Filtered totals</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="py-2 pr-4">Currency</th>
                                    <th className="py-2 pr-4">Booking value</th>
                                    <th className="py-2 pr-4">
                                        Booking engine
                                    </th>
                                    <th className="py-2 pr-4">
                                        Channel manager
                                    </th>
                                    <th className="py-2">Outstanding</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {bookingTotals.map((t) => (
                                    <tr key={t.currency}>
                                        <td className="py-2 pr-4 font-medium">
                                            {t.currency}
                                        </td>
                                        <td className="py-2 pr-4">
                                            <MoneyText
                                                amount={t.value}
                                                currency={t.currency}
                                                decimals={2}
                                            />
                                        </td>
                                        <td className="py-2 pr-4">
                                            <MoneyText
                                                amount={
                                                    t.commissions.booking_engine
                                                }
                                                currency={t.currency}
                                                decimals={2}
                                            />
                                        </td>
                                        <td className="py-2 pr-4">
                                            <MoneyText
                                                amount={
                                                    t.commissions
                                                        .channel_manager
                                                }
                                                currency={t.currency}
                                                decimals={2}
                                            />
                                        </td>
                                        <td className="py-2">
                                            <MoneyText
                                                amount={t.outstanding}
                                                currency={t.currency}
                                                decimals={2}
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}

            {!bookings.data.length ? (
                <EmptyState
                    title="No commission bookings in this period"
                    description="Adjust the date range or filters to inspect other bookings."
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Reference</th>
                                <th className="px-4 py-3">Property</th>
                                <th className="px-4 py-3">Guest</th>
                                <th className="px-4 py-3">Stay</th>
                                <th className="px-4 py-3">Value</th>
                                <th className="px-4 py-3">Booking engine</th>
                                <th className="px-4 py-3">Channel manager</th>
                                <th className="px-4 py-3">Outstanding</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {bookings.data.map((row) => (
                                <tr
                                    key={`${row.propertyId}-${row.reservationId}`}
                                >
                                    <td className="px-4 py-3 font-mono text-xs">
                                        {row.bookingReference}
                                        <div className="text-muted-foreground">
                                            {row.sourceName}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        {row.propertyName}
                                    </td>
                                    <td className="px-4 py-3">
                                        {row.guestName}
                                    </td>
                                    <td className="px-4 py-3 text-xs">
                                        {row.checkIn ?? '—'} →{' '}
                                        {row.checkOut ?? '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <MoneyText
                                            amount={row.amounts.value}
                                            currency={row.amounts.currency}
                                            decimals={2}
                                        />
                                    </td>
                                    <td className="px-4 py-3">
                                        <MoneyText
                                            amount={
                                                row.amounts.commissions
                                                    .booking_engine
                                            }
                                            currency={row.amounts.currency}
                                            decimals={2}
                                        />
                                    </td>
                                    <td className="px-4 py-3">
                                        <MoneyText
                                            amount={
                                                row.amounts.commissions
                                                    .channel_manager
                                            }
                                            currency={row.amounts.currency}
                                            decimals={2}
                                        />
                                    </td>
                                    <td className="px-4 py-3">
                                        <MoneyText
                                            amount={row.amounts.outstanding}
                                            currency={row.amounts.currency}
                                            decimals={2}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <nav
                aria-label="Commissions pagination"
                className="flex flex-wrap items-center justify-between gap-3 text-sm"
            >
                {bookings.prev_page_url ? (
                    <Link className="underline" href={bookings.prev_page_url}>
                        Previous
                    </Link>
                ) : (
                    <span />
                )}
                <span className="text-muted-foreground">
                    Page {bookings.current_page} of {bookings.last_page} ·{' '}
                    {bookings.total} bookings
                </span>
                {bookings.next_page_url ? (
                    <Link className="underline" href={bookings.next_page_url}>
                        Next
                    </Link>
                ) : (
                    <span />
                )}
            </nav>
        </div>
    );
}
