import { Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { BedDouble } from 'lucide-react';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PropertyMoney } from '@/components/app/property-money';
import { StatusBadge } from '@/components/app/status-badge';
import { TableCell, TableRow } from '@/components/ui/table';
import reservations from '@/routes/reservations';

type Stay = App.Data.Guests.GuestStayData;

export function GuestStays({
    property,
    stays,
    summary,
}: {
    property: string;
    stays: Stay[];
    summary: App.Data.Guests.GuestStaySummaryData | null;
}) {
    const columns: ColumnDef<Stay>[] = [
        {
            accessorKey: 'reference',
            header: 'Booking',
            cell: ({ row: { original: stay } }) => (
                <Link
                    href={reservations.show({
                        property,
                        reservation: stay.reservationId,
                    })}
                    className="font-medium underline underline-offset-4"
                >
                    {stay.reference}
                </Link>
            ),
        },
        {
            id: 'dates',
            header: 'Dates',
            cell: ({ row: { original: stay } }) => (
                <>
                    <DateText value={stay.arrivalDate} />
                    {stay.isDayUse ? (
                        ' · Day use'
                    ) : (
                        <>
                            {' → '}
                            <DateText value={stay.departureDate} />
                        </>
                    )}
                </>
            ),
        },
        { accessorKey: 'room', header: 'Room' },
        {
            accessorKey: 'source',
            header: 'Source',
            cell: ({ row }) => row.original.source ?? '—',
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row: { original: stay } }) => (
                <StatusBadge tone={stay.isInHouse ? 'success' : 'neutral'}>
                    {stay.statusLabel}
                </StatusBadge>
            ),
        },
        { accessorKey: 'nights', header: 'Nights' },
        {
            id: 'spend',
            header: 'Spend, before tax',
            cell: ({ row }) => <PropertyMoney amount={row.original.spend} />,
        },
    ];

    return (
        <div className="min-w-0 space-y-2">
            <DataTable
                label="Stay history"
                columns={columns}
                data={stays}
                getRowId={(row) => String(row.unitId)}
                footer={
                    summary && (
                        <TableRow>
                            <TableCell colSpan={5}>Total</TableCell>
                            <TableCell>{summary.nights}</TableCell>
                            <TableCell>
                                <PropertyMoney amount={summary.spend} />
                            </TableCell>
                        </TableRow>
                    )
                }
                empty={
                    <EmptyState
                        icon={BedDouble}
                        title="No stays yet"
                        description="Checked-in and checked-out stays at this property show here."
                    />
                }
            />
            {stays.some((stay) => !stay.isPrimary) && (
                <p className="text-sm text-muted-foreground">
                    A dash in Spend means another guest was the main guest of
                    that room, so the spend counts for them.
                </p>
            )}
        </div>
    );
}
