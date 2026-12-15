import type { ColumnDef } from '@tanstack/react-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import { show } from '@/routes/guests';

const tones = { checked_in: 'success', checked_out: 'neutral' } as const;
type Stay = {
    id: number;
    reference: string;
    roomType: string;
    arrivalDate: string;
    departureDate: string;
    status: keyof typeof tones;
    statusLabel: string;
};
export type StayPage = {
    data: Stay[];
    current_page: number;
    last_page: number;
};

const columns: ColumnDef<Stay>[] = [
    { accessorKey: 'reference', header: 'Reservation' },
    { accessorKey: 'roomType', header: 'Room type' },
    {
        accessorKey: 'arrivalDate',
        header: 'Arrival',
        cell: ({ row }) => <DateText value={row.original.arrivalDate} />,
    },
    {
        accessorKey: 'departureDate',
        header: 'Departure',
        cell: ({ row }) => <DateText value={row.original.departureDate} />,
    },
    {
        accessorKey: 'status',
        header: 'Status',
        cell: ({ row: { original: stay } }) => (
            <StatusBadge tone={tones[stay.status]}>
                {stay.statusLabel}
            </StatusBadge>
        ),
    },
];

export function StayHistory({
    history,
    property,
    guest,
}: {
    history: StayPage;
    property: string;
    guest: number;
}) {
    return (
        <section className="space-y-3">
            <h2 className="text-lg font-semibold">Stay history</h2>
            <DataTable
                label="Stay history"
                columns={columns}
                data={history.data}
                getRowId={(row) => String(row.id)}
                server={{
                    route: (options) => show({ property, guest }, options),
                    pagination: history,
                }}
                empty={
                    <EmptyState
                        title="No stays yet"
                        description="Checked-in and checked-out stays at this property appear here."
                    />
                }
            />
        </section>
    );
}
