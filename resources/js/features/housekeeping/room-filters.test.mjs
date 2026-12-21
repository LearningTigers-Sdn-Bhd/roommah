import assert from 'node:assert/strict';
import { test } from 'node:test';
import { filterRooms, groupRooms } from './room-filters.ts';

await test('grouping keeps numeric room order, missing times last and priority first without changing source order', () => {
    const rooms = [
        {
            number: '10',
            room_group_name: 'West',
            stay: 'in_house',
            arrival_time: null,
        },
        {
            number: '2',
            room_group_name: 'West',
            stay: 'turnover',
            arrival_time: '12:00',
        },
        {
            number: '3',
            room_group_name: 'West',
            is_priority: true,
            arrival_time: '10:30',
        },
        { number: '5', room_group_name: null },
    ];
    const grouped = groupRooms(rooms, 'group', 'number');
    assert.deepEqual(
        grouped.map(([key]) => key),
        ['West', 'Ungrouped'],
    );
    assert.deepEqual(
        grouped[0][1].map((room) => room.number),
        ['2', '3', '10'],
    );
    for (const order of ['arrival', 'priority'])
        assert.deepEqual(
            groupRooms(rooms, 'none', order)[0][1].map((room) => room.number),
            ['3', '2', '5', '10'],
        );
    assert.deepEqual(filterRooms(rooms, null, 'all', 'stayover', ''), [
        rooms[0],
    ]);
    const dorm = { stay: 'arriving', beds: [{ stay: 'in_house' }] };
    assert.deepEqual(filterRooms([dorm], null, 'all', 'stayover', ''), [dorm]);
    assert.equal(rooms[0].number, '10');
});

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
