# Phase 05 slice 3: room blocks and room status

## Built

- `room_statuses`: one row per room, unique on `room_id`, deleted with the room. `status` is a CHECK of `clean`, `dirty`, `inspected` and defaults to clean. `last_changed_by` points at a user and is null when that user is deleted. No `property_id`, because the room carries the property.
- `bed_statuses`: the same row and rules with `bed_id`, one row per bed.
- The migrations give every existing room and bed a Clean row.
- `HousekeepingStatus` enum with `Clean`, `Dirty` and `Inspected`, and `canTransitionTo()`: Dirty > Clean > Inspected, and any state may become Dirty.
- `CreateRoom`, `GenerateRooms`, `CreateBed` and `GenerateBeds` create the status row in the same transaction. A generated run inserts the rows in one batch.
- `Room` and `Bed` each have a `status()` relation. The room and bed factories create the Clean row, so test data keeps the same invariant.
- `UpdateRoomStatus`: sets one room's status under the property and room locks. The activity log is the history: `from`, `to`, `room_id` and `property_id`. Saving the same status writes nothing.
- `room_blocks`: property, room, optional bed, reason, first and last blocked night, notes, creator and `completed_at`. The room must belong to the property and a bed must belong to the room, enforced by composite foreign keys. CHECK rules cover the reason, the night order, the 365-night limit and a note when the reason is Other.
- One GiST exclusion constraint refuses overlapping open blocks in the database: whole room against whole room, whole room against any of its beds, and a bed against the same bed. Two different beds may overlap. Back-to-back blocks are fine.
- Today is the property's open business date, or `PropertyToday` when no audit has opened one. The date is returned as a plain calendar date so the property's UTC offset never shifts a comparison.
- Create, edit, end and cancel blocks, each under the property, room and block locks, with the date rules repeated inside the Action. SQLSTATE 23P01 is turned into an `ActionRefused` that names the clashing nights.
- A whole-room block that ends sets the room's status to Dirty or Clean, as chosen by staff, from any earlier state. A bed block leaves the room status alone. Ending keeps the dates; cancelling an upcoming block deletes it and keeps its details in the activity log.
- `rooms.block` permission, granted to Owner, Manager and Front desk by default. It does not include `rooms.view`.
- Room blocks page at `/p/{property:code}/front-desk/room-blocks` with open blocks, the latest 50 past blocks, active rooms with their active beds, the reasons and today.

## Ported from estatell

| estatell file                                           | Roommah file                                             | Change                                                                                                                           |
| ------------------------------------------------------- | -------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| `Models/RoomStatus.php`                                 | `app/Models/Rooms/RoomStatus.php`                        | `final`, no `property_id`, no priority, remark, assignee, do-not-disturb or `needs_maintenance`; those belong to housekeeping    |
| `Models/BedStatus.php`                                  | `app/Models/Rooms/BedStatus.php`                         | `final`, no `property_id`, same narrow columns                                                                                   |
| `Enums/HousekeepingStatus.php`                          | `app/Enums/Rooms/HousekeepingStatus.php`                 | Same transition rules; the `Tone` and `movesFor()` helpers are left for the housekeeping board                                   |
| `Actions/Housekeeping/UpdateRoomStatus.php`             | `app/Actions/Rooms/UpdateRoomStatus.php`                 | A plain setter under a lock; no dorm bed fan-out, no out-of-service refusal, no transition refusal                               |
| `Enums/RoomBlockReason.php`                             | `app/Enums/Rooms/RoomBlockReason.php`                    | `final` enum, same cases and labels                                                                                              |
| `Models/RoomBlock.php`                                  | `app/Models/Rooms/RoomBlock.php`                         | `final`, same columns, typed scopes for open, overlapping, current or upcoming, and past                                         |
| `Services/Rooms/RoomBlockConflicts.php`                 | `app/Services/Rooms/RoomBlockConflicts.php`              | `final`, same overlap query, message names the clashing block, 23P01 detection added                                             |
| `Actions/Rooms/{Create,Update,End,Cancel}RoomBlock.php` | `app/Actions/Rooms/`                                     | `final`, every refusal throws `ActionRefused`; no `InventoryChanged`, no `SetNeedsMaintenance`; date rules checked after locking |
| `Http/Requests/Rooms/RoomBlockRequest.php`              | `app/Http/Requests/Rooms/RoomBlockRequest.php`           | `Input` helpers, `size:1` on create, property checks with one query, strict date format before parsing                           |
| `Enums/PermissionEnum.php` `rooms.block`                | `app/Enums/Staff/PermissionEnum.php`                     | Same name, Owner, Manager and Front desk by default                                                                              |
| `docs/05-rooms/04-room-blocks-and-statuses.md` page     | `app/Http/Controllers/Rooms/RoomBlockPageController.php` | Page component `rooms/room-blocks/index`, eager-loaded lists                                                                     |

## Left out

- Priority, remark, assignee, do-not-disturb and `needs_maintenance`. Housekeeping adds them in phase 12.
- The housekeeping board, bed status writing and the dorm fan-out. Phase 12.
- The night audit marking rooms dirty. Phase 20.
- `InventoryChanged` and any availability subtraction. They arrive with availability.
- `SetNeedsMaintenance` on block create; the field does not exist yet.
- The "a block cannot cover a night with a stay" check. It needs reservations; see Open.
- No route for `UpdateRoomStatus`: the room block end action is its only caller in this slice.

## Fixed while porting

| ID or new | Problem                                                                                           | Fix                                                                                                 | Test                           |
| --------- | ------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- | ------------------------------ |
| NEW-1     | estatell duplicates `property_id` on both status tables, so it can drift from the room.           | The row reaches its property through `room_id` or `bed_id` only.                                    | `RoomStatusTest`               |
| NEW-2     | estatell creates the status row in some room paths but not in generated runs.                     | Every Action that creates a room or bed creates the row; generated runs insert in one batch.        | `RoomStatusTest`               |
| NEW-3     | estatell has no database guard against two overlapping blocks; a race can create both.            | One GiST exclusion constraint on the open rows, with the whole-room bed range covering every bed.   | `RoomBlockDatabaseTest`        |
| NEW-4     | estatell compares dates as Carbon instants, so a property east of UTC treats today as tomorrow.   | `PropertyBusinessDate` returns the calendar day as a plain date; comparisons are date against date. | `RoomBlockTest` time zone test |
| NEW-5     | estatell answers a clash with a refusal object that the controller turns into a toast.            | The Action throws `ActionRefused`; the existing handler makes it a toast or a 422.                  | `RoomBlockTest`                |
| NEW-6     | A block form sends a list of room ids but estatell validates each id with its own `exists` query. | One query for every chosen room, and a 404 when an id is outside the property.                      | `RoomBlockInputTest`           |

## Behavior changes

- A status change is written to the activity log with the state it left and entered. There was no such entry before.
- The status setter accepts any state. The transition rules are on the enum, and the housekeeping board will apply them in phase 12, because ending a block may set Clean or Dirty from any state.
- The block page lists ended early and over blocks together in "past"; each row still says whether it ended or its nights passed.
- The page sends `statuses` and `maxNights` in addition to the five props named in the slice, because the end dialog needs the two choices and the date picker needs the limit.

## Frontend contract

Room blocks page: `auth`, `property.access`, `scopeBindings()`, `can:rooms.block`.

| Method and URL                                  | Route name                | Page component            | Props                                                                                                                                                                                                                                       | Permission    |
| ----------------------------------------------- | ------------------------- | ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------- |
| `GET /p/{property:code}/front-desk/room-blocks` | `rooms.room-blocks.index` | `rooms/room-blocks/index` | `openBlocks` (`RoomBlockData[]`), `pastBlocks` (`RoomBlockData[]`, latest 50), `rooms` (`RoomBlockRoomData[]`), `reasons` (`{ value, label }[]`), `today` (`Y-m-d`), `statuses` (`{ value, label }[]`, Dirty then Clean), `maxNights` (365) | `rooms.block` |

Block routes: `auth`, `property.access`, `scopeBindings()`, `can:rooms.block`.

| Method and URL                                                      | Route name                 | Response                                                |
| ------------------------------------------------------------------- | -------------------------- | ------------------------------------------------------- |
| `POST /p/{property:code}/front-desk/room-blocks`                    | `rooms.room-blocks.store`  | Redirect back with a success toast or the refusal       |
| `PUT /p/{property:code}/front-desk/room-blocks/{roomBlock}`         | `rooms.room-blocks.update` | Redirect back with "Block saved." or "Nothing changed." |
| `POST /p/{property:code}/front-desk/room-blocks/{roomBlock}/end`    | `rooms.room-blocks.end`    | Redirect back with a success toast or the refusal       |
| `POST /p/{property:code}/front-desk/room-blocks/{roomBlock}/cancel` | `rooms.room-blocks.cancel` | Redirect back with a success toast or the refusal       |

Data shapes:

```text
RoomBlockData     id, room_id, room_number, bed_id, bed_label, reason, starts_on, ends_on, notes, state
                  state: upcoming | in_progress | ended | past
RoomBlockRoomData id, number, beds: RoomBlockBedData[]
RoomBlockBedData  id, label
```

Form rules:

| Form route   | Fields and rules                                                                                                                                                                                                                                                                                                                                                            | On success                                                                                        | On refusal                                                                                                                                        |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| Create block | `room_ids` required list of exactly 1 id (bulk arrives in the next part); `bed_id` nullable int, only with one room, active and in that room; `reason` required enum; `starts_on` required `Y-m-d`, today or later; `ends_on` required `Y-m-d`, today or later, not before the first night, at most 365 nights; `notes` optional ≤500 and required when the reason is Other | Redirect back with "Room 201 blocked." or "Room 12, bed A3 blocked."                              | Field errors for dates, reason, notes, archived rooms and beds; a clash names the other block in an error toast; another property's room is a 404 |
| Edit block   | Same fields without `room_ids` and `bed_id`. Upcoming: both nights may change. In progress: the first night must stay and the last night is today or later. Ended and over blocks refuse.                                                                                                                                                                                   | Redirect back with "Block saved."; no change gives "Nothing changed."                             | Field errors; a clash names the other block; an ended or over block answers an error toast                                                        |
| End block    | `status` required for a whole-room block, `dirty` or `clean`; ignored for a bed block. The block must be in progress.                                                                                                                                                                                                                                                       | Redirect back with "Room 201 is back in service."; the room status changes for a whole-room block | Field error when the status is missing; error toast when the block has not started or has already ended                                           |
| Cancel block | No fields. The block must be upcoming.                                                                                                                                                                                                                                                                                                                                      | Redirect back with "Block cancelled."                                                             | Error toast when the block has started or has ended                                                                                               |

Ids in the URL (`roomBlock`) accept digits only. Text or a number longer than 18 digits answers 404.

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
- The "a block cannot cover a night with a stay" check needs reservations. Add it to `CreateRoomBlock` and `UpdateRoomBlock` in phase 09 with the assigned-night service, under the same room lock.
- A day-use guard also needs `unit_day_uses`; add it with the reservations phase.
