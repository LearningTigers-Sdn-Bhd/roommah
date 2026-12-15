import assert from 'node:assert/strict';
import { test } from 'node:test';
import { filterRooms } from './room-filters.ts';

await test('my priority queue excludes blocked and unassigned rooms even when all have a dirty raw status', () => {
    const room = {
        number: 'D2',
        room_type_name: 'Dorm',
        room_group_name: 'North wing',
        assigned_to: 7,
        is_priority: true,
        status: 'dirty',
        raw_status: 'dirty',
    };
    const unassigned = {
        ...room,
        number: 'D3',
        assigned_to: null,
        room_group_name: null,
    };
    const rooms = [
        room,
        unassigned,
        { ...room, number: 'D4', status: 'out_of_service' },
        { ...room, number: 'D5', is_priority: false },
        { ...room, number: 'D6', room_group_name: null },
    ];
    assert.deepEqual(
        filterRooms(rooms, 'dirty', '7', 'is_priority', ' NORTH '),
        [room],
    );
    assert.deepEqual(filterRooms(rooms, 'dirty', 'unassigned', 'all', 'dorm'), [
        unassigned,
    ]);
});
