import type { ColumnDef } from '@tanstack/react-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import type { BlockOptions } from '@/features/rooms/room-block-form';

type Block = App.Data.Rooms.RoomBlockData;
type Props = { blocks: Block[]; reasons: BlockOptions['reasons'] } & (
    | { history: true }
    | {
          history?: false;
          editable: boolean;
          onEdit: (block: Block) => void;
          onFinish: (block: Block) => void;
      }
);
const states: Record<
    string,
    { label: string; tone: 'neutral' | 'warning' | 'success' }
> = {
    in_progress: { label: 'In progress', tone: 'warning' },
    upcoming: { label: 'Upcoming', tone: 'neutral' },
    past: { label: 'Past', tone: 'neutral' },
    ended: { label: 'Ended', tone: 'success' },
};
export function RoomBlockTable(props: Props) {
    const { blocks, reasons, history } = props;
    const columns: ColumnDef<Block>[] = [
        {
            accessorKey: 'room_number',
            header: 'Room',
            cell: ({ row: { original: block } }) => (
                <div className="max-w-40 min-w-24 space-y-1 wrap-anywhere whitespace-normal">
                    <p className="font-medium">{block.room_number}</p>
                    <p className="text-xs text-muted-foreground">
                        {block.bed_id === null
                            ? 'Whole room'
                            : 'Bed ' + block.bed_label}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'reason',
            header: 'Reason',
            cell: ({ row: { original: block } }) => (
                <div className="max-w-72 min-w-36 space-y-1 wrap-anywhere whitespace-normal">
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
            header: 'First night',
            cell: ({ row }) => <DateText value={row.original.starts_on} />,
        },
        {
            accessorKey: 'ends_on',
            header: 'Last night',
            cell: ({ row }) => <DateText value={row.original.ends_on} />,
        },
        {
            accessorKey: 'state',
            header: 'Status',
            cell: ({ row }) => {
                const state = states[row.original.state];
                return (
                    <StatusBadge tone={state.tone}>{state.label}</StatusBadge>
                );
            },
        },
    ];
    if (!props.history && props.editable)
        columns.push({
            id: 'actions',
            header: () => <span className="sr-only">Actions</span>,
            cell: ({ row: { original: block } }) => {
                const action = block.state === 'upcoming' ? 'Cancel' : 'End';
                const unit =
                    ' block for room ' +
                    block.room_number +
                    (block.bed_label ? ', bed ' + block.bed_label : '');
                return (
                    <div className="flex flex-wrap justify-end gap-1">
                        <Button
                            size="sm"
                            variant="outline"
                            aria-label={'Edit' + unit}
                            onClick={() => props.onEdit(block)}
                        >
                            Edit
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            aria-label={action + unit}
                            onClick={() => props.onFinish(block)}
                        >
                            {action} block
                        </Button>
                    </div>
                );
            },
        });
    return (
        <DataTable
            columns={columns}
            data={blocks}
            label={history ? 'Block history' : 'Open blocks'}
            getRowId={(row) => String(row.id)}
            empty={
                <EmptyState
                    title={
                        history
                            ? 'No past blocks'
                            : 'No current or upcoming blocks'
                    }
                />
            }
        />
    );
}
