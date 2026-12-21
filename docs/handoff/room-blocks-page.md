# Room blocks page

## Built

Compared with estatell's Room blocks page, then redesigned.

- Open blocks are a board: "Off sale now" and "Coming up". Each row has the room, reason, a "Back on sale / Starts in" line and a progress bar between the first and last night.
- Search, reason filter and room group filter.
- Tick boxes with bulk "Cancel upcoming" and "End in progress". The routes existed; the page did not use them.
- History is paged (25 rows) and searched and filtered on the server.
- Create/edit dialog: room number chips by room group with All/None, night presets with a summary line, reason tiles.
- The staff section rail items are 56px squares.

## Behavior changes

- Open blocks are no longer a table.
- History was limited to the latest 50 blocks. All of them are now reachable.
- Bulk buttons are disabled above 200 blocks, with the reason shown.
- `RoomBlockData` gains `room_type_name`, `room_group_id`, `nights`. `RoomBlockRoomData` gains `room_type_name`, `room_group_id`. The page gets `roomGroups`, `pastPagination`, `historyFilters`, `maxBulk`.

## Results

Run before the commit:

- `php artisan test --compact --parallel tests/Feature/Rooms`: 324 passed.
- `vendor/bin/phpstan analyse --memory-limit=1G`: 0 errors.
- `composer audit`, `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`: passed.

## Open

- Not tried in a browser: bulk end, saving from the new dialog, history page 2, the 200 limit, dark theme.
- Phone width was checked before the last change to the duration row, not after.
