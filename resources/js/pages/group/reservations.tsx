import { Head, Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { QueryForm } from '@/components/app/query-form';
import { StatusBadge } from '@/components/app/status-badge';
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

            <QueryForm
                url={reservations.url(group.id)}
                values={{
                    property: filters.property ?? '',
                    search: filters.search ?? '',
                    from: filters.from ?? '',
                    to: filters.to ?? '',
                }}
                fields={[
                    {
                        name: 'property',
                        label: 'Property',
                        options: {
                            '': 'All properties',
                            ...Object.fromEntries(
                                properties.map((p) => [
                                    p.code,
                                    `${p.name} (${p.code})`,
                                ]),
                            ),
                        },
                    },
                    { name: 'search', label: 'Reference or guest' },
                    { name: 'from', label: 'From', type: 'date' },
                    { name: 'to', label: 'To', type: 'date' },
                ]}
                submit="Filter"
            />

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
