import type { Room } from '@/features/housekeeping/room-card';
import type { Status } from '@/features/housekeeping/status-labels';

export type Grouping = 'group' | 'type' | 'none';
export type Sort = 'number' | 'priority' | 'arrival' | 'departure' | 'assigned';

export function groupRooms(rooms: Room[], group: Grouping, sort: Sort) {
    const groups = new Map<string, Room[]>();
    for (const room of rooms) {
        const name =
            group === 'group'
                ? (room.room_group_name ?? 'Ungrouped')
                : group === 'type'
                  ? room.room_type_name
                  : 'Rooms';
        const rows = groups.get(name) ?? [];
        rows.push(room);
        groups.set(name, rows);
    }
    function value(room: Room) {
        switch (sort) {
            case 'priority':
                return room.is_priority ? '0' : '1';
            case 'arrival':
                return room.arrival_time ?? '\uffff';
            case 'departure':
                return room.departure_time ?? '\uffff';
            case 'assigned':
                return room.assignee_name ?? '\uffff';
            default:
                return room.number;
        }
    }
    const collator = new Intl.Collator('en', { numeric: true });
    for (const rows of groups.values())
        rows.sort(
            (a, b) =>
                collator.compare(value(a), value(b)) ||
                collator.compare(a.number, b.number),
        );
    return [...groups];
}

export type Flag =
    | 'all'
    | 'is_priority'
    | 'do_not_disturb'
    | 'needs_maintenance'
    | 'cleaning_in_progress'
    | 'arriving_today'
    | 'stayover'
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
            (flag === 'all' ||
                (flag === 'stayover'
                    ? room.stay === 'in_house' ||
                      room.beds?.some((bed) => bed.stay === 'in_house')
                    : room[flag])) &&
            (assignee === 'all' ||
                String(room.assigned_to ?? 'unassigned') === assignee) &&
            (!query ||
                room.number.toLowerCase().includes(query) ||
                room.room_type_name.toLowerCase().includes(query) ||
                room.room_group_name?.toLowerCase().includes(query)),
    );
}
