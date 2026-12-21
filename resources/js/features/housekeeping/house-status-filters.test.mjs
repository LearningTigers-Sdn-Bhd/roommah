import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    filterStatus,
    summary,
    cleaningProgress,
    exportKeys,
} from './house-status-filters.ts';

const arrival = { room: '101', roomId: 1, kind: 'in', pax: 2, flags: ['TL'] };
const cleaning = {
    ...arrival,
    roomId: 2,
    cleaning: { housekeeper: 'Alex', outTime: null },
};
const done = {
    ...arrival,
    roomId: 3,
    cleaning: { housekeeper: 'Sam', outTime: '11:10' },
};

await test('unfinished includes active work but excludes completed, blocked and unassigned rooms', () => {
    const rooms = [
        arrival,
        cleaning,
        done,
        { ...arrival, kind: 'management' },
        { ...arrival, roomId: null },
    ];
    assert.deepEqual(filterStatus(rooms, 'todo', ''), [arrival, cleaning]);
    assert.deepEqual(filterStatus(rooms, 'started', 'alex'), [cleaning]);
    assert.deepEqual(filterStatus(rooms, 'done', 'tour leader'), [done]);
    assert.deepEqual(filterStatus(rooms, 'waiting', ''), [arrival]);
});

await test('moves count guests once, shared rooms count once and missing assignments stay separate', () => {
    assert.equal(
        summary([
            { ...arrival, kind: 'move_out' },
            { ...arrival, kind: 'move_in', roomId: 2 },
            arrival,
        ]),
        '2 rooms · 4 guests',
    );
    assert.equal(
        summary([{ ...arrival, roomId: null }]),
        '0 rooms · 1 unassigned · 2 guests',
    );
});

await test('search and filter include assigned staff before cleaning and the actual cleaner afterwards', () => {
    const assigned = { ...arrival, assigneeId: 5 };
    const completed = {
        ...done,
        assigneeId: 5,
        cleaning: { ...done.cleaning, housekeeperId: 6 },
    };
    const staff = new Map([
        [5, 'Ari'],
        [6, 'Sam'],
    ]);
    const list = [arrival, assigned, completed];
    assert.deepEqual(filterStatus(list, '', 'ari', 'all', staff), [assigned]);
    assert.deepEqual(filterStatus(list, '', '', '5', staff), [assigned]);
    assert.deepEqual(filterStatus(list, 'done', '', '6', staff), [completed]);
    assert.deepEqual(filterStatus(list, '', '', 'unassigned', staff), [
        arrival,
    ]);
});

await test('cleaning progress counts a turnover once and excludes owner use and unassigned stays', () => {
    assert.deepEqual(
        cleaningProgress([
            arrival,
            done,
            { ...done, kind: 'out' },
            { ...arrival, roomId: null },
            { ...arrival, roomId: 4, kind: 'management' },
        ]),
        { total: 2, cleaned: 1 },
    );
});

await test('only a deliberate full-day export sends an empty key list', () => {
    assert.deepEqual(exportKeys('all', ['a'], ['b']), []);
    assert.deepEqual(exportKeys('filtered', ['a'], ['b']), ['a']);
    assert.deepEqual(exportKeys('selected', ['a'], ['b']), ['b']);
    assert.equal(exportKeys('filtered', [], ['b']), null);
    assert.equal(exportKeys('selected', ['a'], Array(501).fill('a')), null);
});
