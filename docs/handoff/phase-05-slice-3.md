# Phase 05 slice 3: room blocks and room status

## Built

- `room_statuses`: one row per room, unique on `room_id`, deleted with the room. `status` is a CHECK of `clean`, `dirty`, `inspected` and defaults to clean. `last_changed_by` points at a user and is null when that user is deleted. No `property_id`, because the room carries the property.
- `bed_statuses`: the same row and rules with `bed_id`, one row per bed.
- The migrations give every existing room and bed a Clean row.
- `HousekeepingStatus` enum with `Clean`, `Dirty` and `Inspected`, and `canTransitionTo()`: Dirty > Clean > Inspected, and any state may become Dirty.
- `CreateRoom`, `GenerateRooms`, `CreateBed` and `GenerateBeds` create the status row in the same transaction. A generated run inserts the rows in one batch.
- `Room` and `Bed` each have a `status()` relation. The room and bed factories create the Clean row, so test data keeps the same invariant.
- `UpdateRoomStatus`: sets one room's status under the property and room locks. The activity log is the history: `from`, `to`, `room_id` and `property_id`. Saving the same status writes nothing.

## Ported from estatell

| estatell file                               | Roommah file                             | Change                                                                                                                        |
| ------------------------------------------- | ---------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `Models/RoomStatus.php`                     | `app/Models/Rooms/RoomStatus.php`        | `final`, no `property_id`, no priority, remark, assignee, do-not-disturb or `needs_maintenance`; those belong to housekeeping |
| `Models/BedStatus.php`                      | `app/Models/Rooms/BedStatus.php`         | `final`, no `property_id`, same narrow columns                                                                                |
| `Enums/HousekeepingStatus.php`              | `app/Enums/Rooms/HousekeepingStatus.php` | Same transition rules; the `Tone` and `movesFor()` helpers are left for the housekeeping board                                |
| `Actions/Housekeeping/UpdateRoomStatus.php` | `app/Actions/Rooms/UpdateRoomStatus.php` | A plain setter under a lock; no dorm bed fan-out, no out-of-service refusal, no transition refusal                            |
| `Models/Room.php` status relation           | `app/Models/Rooms/Room.php`              | Same relation                                                                                                                 |
| `database/migrations` room statuses         | new migrations                           | Clean `create` migration per table, with the backfill inside                                                                  |

## Left out

- Priority, remark, assignee, do-not-disturb and `needs_maintenance`. Housekeeping adds them in phase 12.
- The housekeeping board, bed status writing and the dorm fan-out. Phase 12.
- The night audit marking rooms dirty. Phase 20.
- No route for `UpdateRoomStatus`: the room block end action is its only caller in this slice.

## Fixed while porting

| ID or new | Problem                                                                                 | Fix                                                                                          | Test             |
| --------- | --------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- | ---------------- |
| NEW-1     | estatell duplicates `property_id` on both status tables, so it can drift from the room. | The row reaches its property through `room_id` or `bed_id` only.                             | `RoomStatusTest` |
| NEW-2     | estatell creates the status row in some room paths but not in generated runs.           | Every Action that creates a room or bed creates the row; generated runs insert in one batch. | `RoomStatusTest` |

## Behavior changes

- A status change is written to the activity log with the state it left and entered. There was no such entry before.
- The setter accepts any state. The transition rules are on the enum, and the housekeeping board will apply them in phase 12, because ending a block may set Clean or Dirty from any state.

## Frontend contract

Part A adds no route and no page. The tables and the setter are used by the block routes in Part B.

## Results

```text
npm run check:fix
pass: Formatting completed for checked files
pass: Found no warnings or lint errors in 64 files

composer ci:check
pint: passed
phpstan: passed, 0 errors
pest: 631 tests, 3988 assertions, passed

composer audit
No security vulnerability advisories found.
```

## Open

- The housekeeping board, bed status changes and the extra status fields come in phase 12.
- `room_statuses` has no `property_id`; a query for one property's statuses joins through `rooms`.
