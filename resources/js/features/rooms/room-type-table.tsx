import { Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Archive, ArchiveRestore } from 'lucide-react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import type { RoomTypeOptions } from '@/features/rooms/room-type-form';
import { edit } from '@/routes/rooms/room-types';

type RoomType = App.Data.Rooms.RoomTypeData;
export function RoomTypeTable({
    property,
    roomTypes,
    sellUnits,
    editable,
    view,
    onArchive,
}: {
    property: string;
    roomTypes: RoomType[];
    sellUnits: RoomTypeOptions['sellUnits'];
    editable: boolean;
    view: boolean;
    onArchive: (type: RoomType) => void;
}) {
    const columns: ColumnDef<RoomType>[] = [
        {
            accessorKey: 'name',
            header: 'Room type',
            cell: ({ row: { original: type } }) => (
                <div className="max-w-64 min-w-32 wrap-anywhere whitespace-normal">
                    <p className="font-medium">{type.name}</p>
                    {type.print_label && (
                        <p className="font-mono text-xs text-muted-foreground">
                            {type.print_label}
                        </p>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'sell_unit',
            header: 'Sold as',
            cell: ({ row }) =>
                sellUnits.find(
                    (option) => option.value === row.original.sell_unit,
                )?.label,
        },
        {
            accessorKey: 'max_adults',
            header: 'Capacity',
            cell: ({ row: { original: type } }) => (
                <div className="space-y-1 tabular-nums">
                    <p>
                        Adults: {type.max_adults} · Children:{' '}
                        {type.max_children}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Guests included: {type.base_occupancy}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'archived',
            header: 'Status',
            cell: ({ row }) =>
                row.original.archived ? (
                    <StatusBadge>Archived</StatusBadge>
                ) : (
                    <StatusBadge tone="success">Active</StatusBadge>
                ),
        },
        {
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row: { original: type } }) => {
                const action = editable && !type.archived ? 'Edit' : 'View';
                return (
                    <div className="flex flex-wrap justify-end gap-1">
                        {view && (
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={edit({ property, roomType: type })}
                                    aria-label={action + ' ' + type.name}
                                >
                                    {action}
                                </Link>
                            </Button>
                        )}
                        {editable && (
                            <Button
                                variant="ghost"
                                size="sm"
                                aria-label={
                                    (type.archived ? 'Restore ' : 'Archive ') +
                                    type.name
                                }
                                onClick={() => onArchive(type)}
                            >
                                {type.archived ? (
                                    <>
                                        <ArchiveRestore />
                                        Restore
                                    </>
                                ) : (
                                    <>
                                        <Archive />
                                        Archive
                                    </>
                                )}
                            </Button>
                        )}
                    </div>
                );
            },
        },
    ];
    return (
        <div className="min-w-0">
            <DataTable
                label="Room types"
                columns={columns}
                data={roomTypes}
                getRowId={(row) => String(row.id)}
                empty={
                    <EmptyState
                        title="No room types yet"
                        description={
                            editable
                                ? 'Create a room type before adding rooms.'
                                : undefined
                        }
                    />
                }
            />
        </div>
    );
}
