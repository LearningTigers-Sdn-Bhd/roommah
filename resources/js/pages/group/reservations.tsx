import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { reservations } from '@/routes/group';

type BookingRow = {
    id: number;
    reference: string;
    status: string;
    propertyCode: string;
    propertyName: string;
    booker: string | null;
    arrival: string | null;
    departure: string | null;
    currency: string | null;
    roomTotal: string | null;
    balance: string | null;
    url: string;
};

type Props = {
    group: { id: number; name: string };
    properties: App.Data.Property.PropertySummaryData[];
    excludedProperties: string[];
    filters: {
        property?: string | null;
        search?: string | null;
        status?: string | null;
        from?: string | null;
        to?: string | null;
    };
    bookings: {
        data: BookingRow[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function GroupReservations({
    group,
    properties,
    excludedProperties,
    filters,
    bookings,
}: Props) {
    const [property, setProperty] = useState(filters.property ?? '');
    const [search, setSearch] = useState(filters.search ?? '');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    function apply(e: React.FormEvent) {
        e.preventDefault();
        const query: Record<string, string> = {};
        if (property) query.property = property;
        if (search.trim()) query.search = search.trim();
        if (from) query.from = from;
        if (to) query.to = to;
        router.get(reservations.url(group.id, { query }));
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Reservations · ${group.name}`} />
            <PageHeader
                title={`Group reservations · ${group.name}`}
                description="Search and filter reservations across your authorized properties."
            />

            {excludedProperties.length > 0 && (
                <p className="rounded-lg border bg-muted/30 p-3 text-xs text-muted-foreground">
                    Excluded properties (missing Reservations permission):{' '}
                    {excludedProperties.join(', ')}
                </p>
            )}

            <form
                onSubmit={apply}
                className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-5"
            >
                <select
                    aria-label="Filter by property"
                    className="rounded-md border bg-background px-3 py-2 text-sm"
                    value={property}
                    onChange={(e) => setProperty(e.target.value)}
                >
                    <option value="">All properties</option>
                    {properties.map((p) => (
                        <option key={p.code} value={p.code}>
                            {p.name} ({p.code})
                        </option>
                    ))}
                </select>
                <Input
                    type="search"
                    aria-label="Search reference or guest"
                    placeholder="Reference or guest"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <Input
                    type="date"
                    aria-label="From date"
                    value={from}
                    onChange={(e) => setFrom(e.target.value)}
                />
                <Input
                    type="date"
                    aria-label="To date"
                    value={to}
                    onChange={(e) => setTo(e.target.value)}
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
                            setProperty('');
                            setSearch('');
                            setFrom('');
                            setTo('');
                            router.get(reservations.url(group.id));
                        }}
                    >
                        Reset
                    </Button>
                </div>
            </form>

            {!bookings.data.length ? (
                <EmptyState title="No reservations match these filters" />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Reference</th>
                                <th className="px-4 py-3">Property</th>
                                <th className="px-4 py-3">Guest</th>
                                <th className="px-4 py-3">Stay</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">
                                    Room total
                                </th>
                                <th className="px-4 py-3 text-right">
                                    Balance
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {bookings.data.map((b) => (
                                <tr
                                    key={`${b.propertyCode}-${b.id}`}
                                    className="hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3 font-mono text-xs">
                                        <Link
                                            href={b.url}
                                            className="font-semibold underline"
                                        >
                                            {b.reference}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3">
                                        {b.propertyName}{' '}
                                        <span className="font-mono text-xs text-muted-foreground">
                                            {b.propertyCode}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3">
                                        {b.booker ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-xs">
                                        {b.arrival ? (
                                            <DateText value={b.arrival} />
                                        ) : (
                                            '—'
                                        )}{' '}
                                        →{' '}
                                        {b.departure ? (
                                            <DateText value={b.departure} />
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusBadge tone="neutral">
                                            {b.status.replaceAll('_', ' ')}
                                        </StatusBadge>
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {b.roomTotal && b.currency ? (
                                            <MoneyText
                                                amount={b.roomTotal}
                                                currency={b.currency}
                                                decimals={2}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {b.balance && b.currency ? (
                                            <MoneyText
                                                amount={b.balance}
                                                currency={b.currency}
                                                decimals={2}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <nav
                aria-label="Group reservations pagination"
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
