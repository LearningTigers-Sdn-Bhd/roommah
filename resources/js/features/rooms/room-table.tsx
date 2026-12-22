import type { ColumnDef } from '@tanstack/react-table';
import { Archive, ArchiveRestore, BedSingle, Pencil } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { FilterBar } from '@/components/app/filter-bar';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Can } from '@/components/app/can';

type Room = App.Data.Rooms.RoomData;
export type RoomInventory = {
    rooms: Room[];
    beds: App.Data.Rooms.BedData[];
    groups: App.Data.Rooms.RoomGroupData[];
    roomTypes: App.Data.Rooms.RoomTypeData[];
    bedsOn: boolean;
};
export function RoomTable({
    rooms,
    beds,
    groups,
    roomTypes,
    bedsOn,
    editable,
    onEdit,
    onArchive,
    onBeds,
}: RoomInventory & {
    editable: boolean;
    onEdit: (room: Room) => void;
    onArchive: (room: Room) => void;
    onBeds: (room: Room) => void;
}) {
    const [search, setSearch] = useState('');
    const types = new Map(roomTypes.map((type) => [type.id, type]));
    const groupNames = new Map(groups.map((group) => [group.id, group.name]));
    const bedCounts = new Map<number, number>();
    for (const bed of beds) {
        const count = bedCounts.get(bed.room_id) ?? 0;
        bedCounts.set(bed.room_id, bed.archived ? count : count + 1);
    }
    const needle = search.toLowerCase();
    const filtered = !needle
        ? rooms
        : rooms.filter((room) =>
              [
                  room.number,
                  room.print_label,
                  types.get(room.room_type_id)?.name,
                  room.room_group_id && groupNames.get(room.room_group_id),
              ].some((value) => value && value.toLowerCase().includes(needle)),
          );
    const columns: ColumnDef<Room>[] = [
        {
            accessorKey: 'number',
            header: 'Room',
            cell: ({ row: { original: room } }) => (
                <div className="max-w-48 min-w-16 wrap-anywhere whitespace-normal">
                    <p className="font-medium">{room.number}</p>
                    {room.print_label && (
                        <p className="font-mono text-xs text-muted-foreground">
                            {room.print_label}
                        </p>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'room_type_id',
            header: 'Room type',
            cell: ({ row: { original: room } }) => {
                const type = types.get(room.room_type_id);
                return (
                    <div className="max-w-56 min-w-32 wrap-anywhere whitespace-normal">
                        {type?.name}{' '}
                        {type?.archived && (
                            <StatusBadge>Archived type</StatusBadge>
                        )}
                    </div>
                );
            },
        },
        {
            accessorKey: 'room_group_id',
            header: 'Group',
            cell: ({ row: { original: room } }) => (
                <span className="block max-w-48 min-w-28 wrap-anywhere whitespace-normal">
                    {room.room_group_id
                        ? groupNames.get(room.room_group_id)
                        : 'Ungrouped'}
                </span>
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
    ];
    if (bedsOn || beds.length > 0)
        columns.push({
            id: 'beds',
            header: 'Beds',
            cell: ({ row: { original: room } }) => {
                const count = bedCounts.get(room.id);
                if (
                    count === undefined &&
                    (!bedsOn ||
                        types.get(room.room_type_id)?.sell_unit !== 'bed')
                )
                    return null;
                return (
                    <Can permission="rooms.view" fallback={count ?? 0}>
                        <Button
                            variant="outline"
                            size="sm"
                            aria-label={'Beds in room ' + room.number}
                            onClick={() => onBeds(room)}
                        >
                            <BedSingle />
                            Beds ({count ?? 0})
                        </Button>
                    </Can>
                );
            },
        });
    if (editable)
        columns.push({
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row: { original: room } }) => (
                <div className="flex flex-wrap justify-end gap-1">
                    {!room.archived && (
                        <Button
                            variant="outline"
                            size="sm"
                            aria-label={'Edit room ' + room.number}
                            onClick={() => onEdit(room)}
                        >
                            <Pencil />
                            Edit
                        </Button>
                    )}
                    <Button
                        variant="ghost"
                        size="sm"
                        aria-label={
                            (room.archived
                                ? 'Restore room '
                                : 'Archive room ') + room.number
                        }
                        onClick={() => onArchive(room)}
                    >
                        {room.archived ? (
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
                </div>
            ),
        });
    return (
        <div className="min-w-0 space-y-4">
            {(rooms.length > 0 || search) && (
                <FilterBar
                    search={search}
                    label="Search rooms, types or groups"
                    onSearch={setSearch}
                >
                    {search && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setSearch('')}
                        >
                            Clear
                        </Button>
                    )}
                </FilterBar>
            )}
            <DataTable
                label="Rooms"
                columns={columns}
                data={filtered}
                getRowId={(row) => String(row.id)}
                empty={
                    <EmptyState
                        title={search ? 'No matching rooms' : 'No rooms yet'}
                    />
                }
            />
        </div>
    );
}
