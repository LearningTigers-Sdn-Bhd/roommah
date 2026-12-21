import type { ColumnDef } from '@tanstack/react-table';
import type { ComponentProps, ReactNode } from 'react';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import type { BlockOptions } from '@/features/rooms/room-block-form';

type Block = App.Data.Rooms.RoomBlockData;
type Props = {
    blocks: Block[];
    reasons: BlockOptions['reasons'];
    empty?: ReactNode;
    server?: ComponentProps<typeof DataTable<Block>>['server'];
};
const states: Record<
    string,
    { label: string; tone: 'neutral' | 'warning' | 'success' }
> = {
    in_progress: { label: 'In progress', tone: 'warning' },
    upcoming: { label: 'Upcoming', tone: 'neutral' },
    past: { label: 'Past', tone: 'neutral' },
    ended: { label: 'Ended', tone: 'success' },
};
export function RoomBlockTable({ blocks, reasons, empty, server }: Props) {
    const columns: ColumnDef<Block>[] = [
        {
            accessorKey: 'room_number',
            header: 'Room',
            cell: ({ row: { original: block } }) => (
                <div className="max-w-40 min-w-24 space-y-1 wrap-anywhere whitespace-normal">
                    <p className="font-medium">
                        {block.room_number}
                        {block.bed_label && ' · Bed ' + block.bed_label}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {block.room_type_name}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'reason',
            header: 'Reason',
            cell: ({ row: { original: block } }) => (
                <div className="max-w-48 min-w-32 space-y-1 wrap-anywhere whitespace-normal">
                    <p>
                        {
                            reasons.find((item) => item.value === block.reason)
                                ?.label
                        }
                    </p>
                    {block.notes && (
                        <p className="text-xs whitespace-pre-wrap text-muted-foreground">
                            {block.notes}
                        </p>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'starts_on',
            header: 'Nights',
            cell: ({ row: { original: block } }) => {
                const state = states[block.state];
                return (
                    <div className="space-y-1">
                        <p>
                            <DateText value={block.starts_on} />
                            {block.ends_on !== block.starts_on && (
                                <>
                                    {' – '}
                                    <DateText value={block.ends_on} />
                                </>
                            )}
                        </p>
                        <p className="flex items-center gap-2 text-xs text-muted-foreground">
                            {block.nights}{' '}
                            {block.nights === 1 ? 'night' : 'nights'}
                            <StatusBadge tone={state.tone}>
                                {state.label}
                            </StatusBadge>
                        </p>
                    </div>
                );
            },
        },
    ];
    return (
        <DataTable
            columns={columns}
            data={blocks}
            label="Block history"
            server={server}
            getRowId={(row) => String(row.id)}
            empty={empty ?? <EmptyState title="No past blocks" />}
        />
    );
}
