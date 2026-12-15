import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Toggle } from '@/components/ui/toggle';
import {
    RoomCard,
    type Room,
    type UpdateAccess,
} from '@/features/housekeeping/room-card';
import { filterRooms, type Flag } from '@/features/housekeeping/room-filters';
import { statuses, type Status } from '@/features/housekeeping/status-labels';

export type HousekeepingBoard = {
    date: string;
    counts: Record<
        Status | 'total' | 'priority' | 'dnd' | 'maintenance',
        number
    >;
    rooms: Room[];
};

const statusKeys = Object.keys(statuses) as Status[];

export function RoomBoard({
    board,
    staff,
    access,
}: {
    board: HousekeepingBoard;
    staff: EnumOption[];
    access: UpdateAccess | null;
}) {
    const [status, setStatus] = useState<Status | null>(null);
    const [search, setSearch] = useState('');
    const [assignee, setAssignee] = useState('all');
    const [flag, setFlag] = useState<Flag>('all');
    const { counts, rooms } = board;
    const assignees = [{ value: 'unassigned', label: 'Unassigned' }, ...staff];
    const visible = filterRooms(rooms, status, assignee, flag, search);
    const filtering =
        status !== null || !!search || assignee !== 'all' || flag !== 'all';
    if (!rooms.length)
        return (
            <EmptyState
                title="No active rooms"
                description="Active rooms for this property will appear here."
            />
        );
    return (
        <div className="grid min-w-0 gap-4">
            <div
                role="group"
                aria-label="Filter by room status"
                className="grid grid-cols-2 gap-2 sm:grid-cols-4"
            >
                {statusKeys.map((key) => (
                    <Toggle
                        key={key}
                        variant="outline"
                        pressed={status === key}
                        onPressedChange={(pressed) =>
                            setStatus(pressed ? key : null)
                        }
                        className="h-auto min-h-12 flex-wrap justify-between gap-1 p-2 data-[state=on]:border-primary data-[state=on]:ring-1 data-[state=on]:ring-primary sm:px-3"
                    >
                        <StatusBadge tone={statuses[key].tone}>
                            {statuses[key].label}
                        </StatusBadge>
                        <span className="text-lg font-semibold tabular-nums">
                            {counts[key]}
                        </span>
                    </Toggle>
                ))}
            </div>
            <div className="grid min-w-0 grid-cols-2 gap-2 lg:grid-cols-4">
                <Input
                    type="search"
                    aria-label="Search by room number, type or group"
                    placeholder="Room number, type or group"
                    className="col-span-2 min-h-11"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />
                <EnumSelect
                    aria-label="Filter by housekeeper"
                    className="min-h-11 w-full min-w-0"
                    value={assignee}
                    onValueChange={setAssignee}
                    options={[
                        { value: 'all', label: 'All staff' },
                        ...assignees,
                    ]}
                />
                <EnumSelect<Flag>
                    aria-label="Filter by task"
                    className="min-h-11 w-full min-w-0"
                    value={flag}
                    onValueChange={setFlag}
                    options={[
                        { value: 'all', label: 'All tasks' },
                        {
                            value: 'is_priority',
                            label: 'Priority (' + counts.priority + ')',
                        },
                        {
                            value: 'do_not_disturb',
                            label: 'Do not disturb (' + counts.dnd + ')',
                        },
                        {
                            value: 'needs_maintenance',
                            label: 'Maintenance (' + counts.maintenance + ')',
                        },
                        {
                            value: 'cleaning_in_progress',
                            label: 'Cleaning in progress',
                        },
                        { value: 'arriving_today', label: 'Arrivals' },
                        { value: 'departing_today', label: 'Departures' },
                    ]}
                />
            </div>
            {filtering && (
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p role="status" className="text-sm text-muted-foreground">
                        Showing {visible.length} of {counts.total} rooms
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        onClick={() => {
                            setSearch('');
                            setFlag('all');
                            setAssignee('all');
                            setStatus(null);
                        }}
                    >
                        Clear filters
                    </Button>
                </div>
            )}
            {visible.length ? (
                <div className="grid min-w-0 grid-cols-[repeat(auto-fill,minmax(min(100%,19rem),1fr))] items-start gap-4">
                    {visible.map((room) => (
                        <RoomCard
                            key={room.room_id}
                            room={room}
                            access={access}
                            assignees={assignees}
                        />
                    ))}
                </div>
            ) : (
                <EmptyState
                    title="No rooms match these filters"
                    description="Try another room number or clear the filters."
                />
            )}
        </div>
    );
}
