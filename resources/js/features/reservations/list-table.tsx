import { Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { index } from '@/actions/App/Http/Controllers/Reservations/ReservationListController';
import { show } from '@/actions/App/Http/Controllers/Reservations/ReservationPageController';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { ReservationStatus } from '@/features/reservations/reservation-status';

type Props = Pick<
    App.Data.Reservations.ReservationListPageData,
    'items' | 'pagination' | 'filters' | 'currency'
> & {
    property: string;
    decimals: number;
};

export function ListTable({
    items,
    pagination,
    filters,
    property,
    currency,
    decimals,
}: Props) {
    const remark = filters.remarkKind;
    const columns: ColumnDef<App.Data.Reservations.ReservationListItemData>[] =
        [
            {
                accessorKey: 'reference',
                header: 'Reference',
                enableSorting: true,
                cell: ({ row: { original: item } }) => (
                    <div className="max-w-56 space-y-1 wrap-anywhere whitespace-normal">
                        <Link
                            className="font-medium underline underline-offset-4 focus-visible:ring-2"
                            href={show({ property, reservation: item.id })}
                        >
                            {item.reference}
                        </Link>
                        {item.bookerName && <p>{item.bookerName}</p>}
                        {item.groupName && (
                            <p className="text-xs text-muted-foreground">
                                {item.groupName}
                            </p>
                        )}
                    </div>
                ),
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <ReservationStatus status={row.original.status} />
                ),
            },
            {
                id: 'arrival',
                header: 'Arrival',
                enableSorting: true,
                cell: ({ row }) =>
                    row.original.firstArrival ? (
                        <DateText value={row.original.firstArrival} />
                    ) : (
                        '—'
                    ),
            },
            {
                id: 'departure',
                header: 'Departure',
                enableSorting: true,
                cell: ({ row }) =>
                    row.original.lastDeparture ? (
                        <DateText value={row.original.lastDeparture} />
                    ) : (
                        '—'
                    ),
            },
            { accessorKey: 'unitCount', header: 'Units' },
            {
                accessorKey: 'bookingSourceName',
                header: 'Source',
                cell: ({ row }) => (
                    <div className="max-w-44 wrap-anywhere whitespace-normal">
                        {row.original.bookingSourceName ?? '—'}
                    </div>
                ),
            },
            {
                id: 'total',
                header: 'Room total',
                enableSorting: true,
                cell: ({ row }) => (
                    <MoneyText
                        amount={row.original.roomTotal}
                        currency={currency}
                        decimals={decimals}
                    />
                ),
            },
            {
                accessorKey: 'balance',
                header: 'Balance',
                enableSorting: true,
                cell: ({ row }) => (
                    <MoneyText
                        amount={row.original.balance}
                        currency={currency}
                        decimals={decimals}
                    />
                ),
            },
        ];
    if (remark) {
        columns.splice(1, 0, {
            id: 'remark',
            header: 'Remark',
            cell: ({ row }) => (
                <p className="min-w-44 wrap-anywhere whitespace-pre-wrap">
                    {row.original.remarks[remark]}
                </p>
            ),
        });
    }
    return (
        <DataTable
            label="Reservations"
            data={items}
            columns={columns}
            getRowId={(item) => String(item.id)}
            server={{
                route: (options) => index(property, options),
                sort: filters.sort,
                pagination,
            }}
            empty={
                <EmptyState
                    title="No matching reservations"
                    description="Try another view or change the search and filters."
                />
            }
        />
    );
}
