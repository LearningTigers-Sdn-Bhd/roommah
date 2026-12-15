import type { Room } from '@/features/housekeeping/room-card';
import type { Status } from '@/features/housekeeping/status-labels';

export type Flag =
    | 'all'
    | 'is_priority'
    | 'do_not_disturb'
    | 'needs_maintenance'
    | 'cleaning_in_progress'
    | 'arriving_today'
    | 'departing_today';

export function filterRooms(
    rooms: Room[],
    status: Status | null,
    assignee: string,
    flag: Flag,
    search: string,
) {
    const query = search.trim().toLowerCase();
    if (!query && status === null && assignee === 'all' && flag === 'all')
        return rooms;
    return rooms.filter(
        (room) =>
            (status === null || room.status === status) &&
            (flag === 'all' || room[flag]) &&
            (assignee === 'all' ||
                String(room.assigned_to ?? 'unassigned') === assignee) &&
            (!query ||
                room.number.toLowerCase().includes(query) ||
                room.room_type_name.toLowerCase().includes(query) ||
                room.room_group_name?.toLowerCase().includes(query)),
    );
}
