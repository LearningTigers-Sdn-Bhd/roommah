import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, index, show } from '@/routes/portal/bookings';

type Props = {
    company: { id: number; name: string };
    bookings: {
        id: number;
        reference: string;
        external_reference: string | null;
        arrival: string | null;
        departure: string | null;
        units: number;
        status: string;
        status_label: string;
        total: string;
        cancellation_requested: boolean;
    }[];
    canBook: boolean;
};

export default function PortalBookingsIndex({
    company,
    bookings,
    canBook,
}: Props) {
    const { currentProperty, propertyCurrency } = usePage().props;
    const propertyCode = currentProperty?.code ?? '';
    const currency = propertyCurrency ?? 'MYR';
    const [search, setSearch] = useState('');

    function submitSearch(e: React.FormEvent) {
        e.preventDefault();
        if (!propertyCode) return;
        router.get(
            index.url(propertyCode, {
                query: search.trim()
                    ? { filter: { search: search.trim() } }
                    : {},
            }),
            {},
            { preserveState: true },
        );
    }

    return (
        <main className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Bookings · ${company.name}`} />
            <PageHeader
                title="Corporate bookings"
                description={company.name}
                actions={
                    canBook && propertyCode ? (
                        <Button asChild size="sm">
                            <Link href={create(propertyCode)}>New booking</Link>
                        </Button>
                    ) : null
                }
            />

            <form
                onSubmit={submitSearch}
                className="flex flex-wrap gap-2 rounded-xl border p-4"
            >
                <Input
                    type="search"
                    aria-label="Search bookings"
                    placeholder="Booking reference or external reference"
                    className="max-w-sm"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <Button type="submit" variant="secondary">
                    Search
                </Button>
            </form>

            {!bookings.length ? (
                <EmptyState
                    title="No bookings found"
                    description={
                        canBook
                            ? 'Create a new corporate booking using your contracted rate plans.'
                            : 'No bookings match your search.'
                    }
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Reference</th>
                                <th className="px-4 py-3">Stay</th>
                                <th className="px-4 py-3">Units</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {bookings.map((b) => (
                                <tr key={b.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3 font-mono text-xs">
                                        {propertyCode ? (
                                            <Link
                                                href={show({
                                                    property: propertyCode,
                                                    reservation: b.id,
                                                })}
                                                className="font-semibold underline"
                                            >
                                                {b.reference}
                                            </Link>
                                        ) : (
                                            b.reference
                                        )}
                                        {b.external_reference && (
                                            <div className="text-muted-foreground">
                                                Ext: {b.external_reference}
                                            </div>
                                        )}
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
                                    <td className="px-4 py-3 tabular-nums">
                                        {b.units}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex flex-wrap gap-1.5">
                                            <StatusBadge tone="neutral">
                                                {b.status_label}
                                            </StatusBadge>
                                            {b.cancellation_requested && (
                                                <StatusBadge tone="warning">
                                                    Cancel requested
                                                </StatusBadge>
                                            )}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium">
                                        <MoneyText
                                            amount={b.total}
                                            currency={currency}
                                            decimals={2}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </main>
    );
}
