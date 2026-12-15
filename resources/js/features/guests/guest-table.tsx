import { Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { GuestBadges } from '@/features/guests/guest-badges';
import type { GuestFilterProps } from '@/features/guests/guest-filters';
import { index, show } from '@/routes/guests';

type Guest = App.Data.Guests.GuestRowData;
export type GuestTableProps = {
    guests: Spatie.LaravelData.PaginatedDataCollection<number, Guest>;
    sort: string;
    filters: GuestFilterProps['filters'];
};

export function GuestTable({
    property,
    guests,
    sort,
    filters,
}: GuestTableProps & { property: string }) {
    const columns: ColumnDef<Guest>[] = [
        {
            id: 'full_name',
            header: 'Guest',
            enableSorting: true,
            cell: ({ row: { original: guest } }) => (
                <div className="max-w-64 min-w-36 space-y-1 wrap-anywhere whitespace-normal">
                    <div className="flex flex-wrap items-center gap-2">
                        <Link
                            href={show({ property, guest: guest.id })}
                            className="rounded-sm font-medium underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            {guest.fullName}
                        </Link>
                        <GuestBadges {...guest} />
                    </div>
                    {guest.tags.length > 0 && (
                        <p className="text-xs text-muted-foreground">
                            {guest.tags.join(', ')}
                        </p>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'email',
            header: 'Email',
            enableSorting: true,
            cell: ({ row }) => (
                <span className="block max-w-64 min-w-44 wrap-anywhere whitespace-normal">
                    {row.original.email || '—'}
                </span>
            ),
        },
        {
            accessorKey: 'phone',
            header: 'Phone',
            enableSorting: true,
            cell: ({ row }) => row.original.phone || '—',
        },
        {
            id: 'nationality',
            header: 'Nationality',
            enableSorting: true,
            cell: ({ row }) => row.original.nationalityName || '—',
        },
        {
            id: 'created_at',
            header: 'Added',
            enableSorting: true,
            cell: ({ row }) => <DateText value={row.original.createdAt} />,
        },
    ];
    const filtered = Object.values(filters).some(Boolean);
    return (
        <DataTable
            label="guests"
            data={guests.data}
            columns={columns}
            getRowId={(row) => String(row.id)}
            server={{
                route: (options) => index(property, options),
                searchKey: 'filter[search]',
                search: filters.search,
                sort,
                pagination: guests.meta,
            }}
            empty={
                <EmptyState
                    title={filtered ? 'No matching guests' : 'No guests yet'}
                    description={
                        filtered
                            ? 'Try a different search or clear the filters.'
                            : undefined
                    }
                />
            }
        />
    );
}
