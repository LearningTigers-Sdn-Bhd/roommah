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
- Bulk create blocks for 1 to 200 rooms with the same nights. A bed is allowed only with one room. Each room is its own transaction; a refused room is listed and the others still block. The toast shows at most three refusals, followed by "and N more." when needed.
- Bulk end and cancel for 1 to 200 block ids. An id of another property is a 404 and nothing changes. The block ids load in one query, not one per id.
- Archiving a room ends its current and upcoming open blocks, including those on its beds. Archiving a bed ends its current and upcoming blocks. Past blocks keep their dates and `completed_at`; restoring reopens nothing and the room status is untouched.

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
| `Http/Requests/Rooms/RoomBlockRequest.php`              | `app/Http/Requests/Rooms/RoomBlockRequest.php`           | `Input` helpers, 1–200 room ids on create, one query for the selection, strict date format before parsing                        |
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
| NEW-6     | A block form sends a list of room ids but estatell validates each id with its own `exists` query. | One query for the entire selection. A valid id outside the property answers 404.                    | `RoomBlockInputTest`           |

## Behavior changes

- A status change is written to the activity log with the state it left and entered. There was no such entry before.
- The status setter accepts any housekeeping state. The transition rules are on the enum, and the housekeeping board will apply them in phase 12, because ending a block may set Clean or Dirty from any state.
- The block page lists ended early and over blocks together in "past"; each row still says whether it ended or its nights passed.
- The page sends `statuses` and `maxNights` in addition to the five props named in the slice, because the end dialog needs the two choices and the date picker needs the limit.
- Bulk end takes one room status for every whole-room block it ends. A bulk cancel leaves the status alone.
- Archived rooms in multi-room creates are listed in the toast. Single-room creates keep field errors for an archived room or bed.
- Bulk end and cancel count blocks. Several blocks may belong to the same room.
- Archive activity now records the number of blocks ended. Both single-room archive and bulk room archive use the same action.

## Frontend contract

Every route below requires authentication and property access. Route model bindings are scoped to the property and, for bed settings, to the room. Unit and block route parameters accept 1–18 digits. Unknown or out-of-scope route IDs answer 404.

### Status rows

Part A adds no standalone status route or page props. New rooms and beds start Clean through the existing settings routes below. Part B and Part C set room status through the end routes. Status history is stored in the activity log.

Paths are relative to `/p/{property:code}/settings/rooms`. Each write redirects back with a toast and adds no page props. The bed routes also require the `BedRoomTypes` feature.

| Method and path       | Route name                  | Fields and rules                                                                                                                                                                                                                                                                                             | Permission     |
| --------------------- | --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------- |
| `POST /`              | `rooms.rooms.store`         | `number` required, trimmed, ≤30 and unique among active property rooms ignoring case. `print_label` optional, ≤12 and stored uppercase. `room_type_id` an active property type. `room_group_id` optional and scoped to the property.                                                                         | `rooms.manage` |
| `POST /generate`      | `rooms.rooms.generate`      | `room_type_id` an active property type, `room_group_id` optional and scoped. `mode=list` takes `list` of labels and ranges up to 2,000 characters. `mode=floors` takes `floor_from` and `floor_to` in 1–99 and `room_from` and `room_to` as 1–4 digit strings. Ranges run forward. At most 200 unique rooms. | `rooms.manage` |
| `POST /{room}/beds`   | `rooms.rooms.beds.store`    | `label` required, trimmed, ≤30 and unique among active beds in the room ignoring case. The room must be an active dorm.                                                                                                                                                                                      | `rooms.manage` |
| `POST /beds/generate` | `rooms.rooms.beds.generate` | `count` required, 1–50. `prefix` optional, ≤10. `room_ids` optional list of up to 200 distinct active property dorm IDs. When omitted, selects the active dorms without active beds.                                                                                                                         | `rooms.manage` |

### Room blocks

Paths are relative to `/p/{property:code}/front-desk/room-blocks`. All writes redirect back, with the room blocks page as the success fallback. Domain refusals appear as an error toast or a 422 for JSON requests. Field errors use standard Laravel validation. For bulk operations, a well-formed room or block selection with an unknown or foreign ID answers 404 before any write.

| Method and path            | Route name                      | Page component            | Props                                                                                                                                                                                                                                                | Permission    |
| -------------------------- | ------------------------------- | ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------- |
| `GET /`                    | `rooms.room-blocks.index`       | `rooms/room-blocks/index` | `openBlocks` and `pastBlocks` (`RoomBlockData[]`, past limited to 50), `rooms` (`RoomBlockRoomData[]`, active rooms and beds), `reasons` (`{value,label}[]`), `statuses` (`{value,label}[]`, Dirty then Clean), `today` (`Y-m-d`), `maxNights` (365) | `rooms.block` |
| `POST /`                   | `rooms.room-blocks.store`       | —                         | Redirect and toast                                                                                                                                                                                                                                   | `rooms.block` |
| `PUT /{roomBlock}`         | `rooms.room-blocks.update`      | —                         | Redirect and toast                                                                                                                                                                                                                                   | `rooms.block` |
| `POST /{roomBlock}/end`    | `rooms.room-blocks.end`         | —                         | Redirect and toast                                                                                                                                                                                                                                   | `rooms.block` |
| `POST /{roomBlock}/cancel` | `rooms.room-blocks.cancel`      | —                         | Redirect and toast                                                                                                                                                                                                                                   | `rooms.block` |
| `POST /bulk-end`           | `rooms.room-blocks.bulk-end`    | —                         | Redirect and toast                                                                                                                                                                                                                                   | `rooms.block` |
| `POST /bulk-cancel`        | `rooms.room-blocks.bulk-cancel` | —                         | Redirect and toast                                                                                                                                                                                                                                   | `rooms.block` |

```text
RoomBlockData     id, room_id, room_number, bed_id, bed_label, reason, starts_on, ends_on, notes, state
                  state = upcoming | in_progress | ended | past
RoomBlockRoomData id, number, beds: RoomBlockBedData[]
RoomBlockBedData  id, label
```

`bed_id`, `bed_label` and `notes` on a block may be null. Nights are inclusive. The shared form fields are `reason` (required, one of `maintenance`, `owner_use`, `out_of_order`, `other`), `starts_on` and `ends_on` (required, real `Y-m-d` dates), and `notes` (nullable, ≤500 characters, required for `other`). The last night must fall on or after both today and the first night. A block covers at most 365 nights.

| Form route  | Fields and rules                                                                                                                                                                                                                     | On success                                                                                                               | On refusal                                                                                                                                                                                                |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Store       | Shared fields. First night is today or later. `room_ids` is a required list of 1–200 distinct positive IDs, up to 18 digits each. `bed_id` is optional and must be an active bed in the chosen room, with exactly one room selected. | Single block toast names its room or bed. Multi-room toast counts blocked rooms.                                         | Field errors for invalid input, an archived single room or bed, or a bed outside the selected room. A clash names the other block. In bulk, archived rooms and clashes are listed while other rooms save. |
| Update      | Shared fields. For an upcoming block, both nights can change and the first is today or later. An in-progress block keeps its first night.                                                                                            | “Block saved.” or “Nothing changed.”                                                                                     | Field errors or an error toast on a clash, ended block or past block.                                                                                                                                     |
| End         | `status` required for a whole-room block. When provided, use `dirty` or `clean`. The block must be in progress.                                                                                                                      | Room or bed is back in service. A whole-room block sets the given room status. A bed block leaves the room status alone. | Field error for missing or invalid status. Error toast for a block which cannot end.                                                                                                                      |
| Cancel      | No fields. The block must be upcoming.                                                                                                                                                                                               | “Block cancelled.” The row is removed and its details stay in the activity log.                                          | Error toast for a block which cannot cancel.                                                                                                                                                              |
| Bulk end    | `block_ids` is a required list of 1–200 distinct positive IDs, up to 18 digits each. `status` is required when any selected whole-room block is in progress. When provided, use `dirty` or `clean`.                                  | Each in-progress block ends in its own transaction. That status is set on each whole room whose block ends.              | Field errors, or a toast listing blocks that could not end.                                                                                                                                               |
| Bulk cancel | Same `block_ids` rules as bulk end.                                                                                                                                                                                                  | Each upcoming block cancels in its own transaction.                                                                      | Field errors, or a toast listing blocks that could not cancel.                                                                                                                                            |

Bulk toasts use success for a fully successful run, info for a mixed run and error when every item was refused. They show up to three refusals, followed by “and N more.” when applicable.

### Archive and restore

Paths are relative to `/p/{property:code}/settings/rooms`. All five routes use `rooms.manage` and redirect back with a toast. The two bed routes also require `BedRoomTypes`. These writes send no page props.

| Method and path                   | Route name                 | Fields and rules                                                             | Result                                                                                    |
| --------------------------------- | -------------------------- | ---------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| `POST /{room}/archive`            | `rooms.rooms.archive`      | No fields. The room must be active.                                          | Archives the room and ends current and upcoming open blocks on the room and all its beds. |
| `POST /archive-many`              | `rooms.rooms.archive-many` | `room_ids` required list of 1–200 distinct property room IDs.                | Same as single archive per room. Already archived rooms are listed in the bulk toast.     |
| `POST /{room}/restore`            | `rooms.rooms.restore`      | No fields. Room must be archived and its room number available.              | Restores the room.                                                                        |
| `POST /{room}/beds/{bed}/archive` | `rooms.rooms.beds.archive` | No fields. The bed must be active.                                           | Archives the bed and ends its current and upcoming open blocks.                           |
| `POST /{room}/beds/{bed}/restore` | `rooms.rooms.beds.restore` | No fields. Bed must be archived, with an active room and an available label. | Restores the bed.                                                                         |

Archive and block completion commit in the same transaction. Past blocks and room status are preserved. Restore reopens zero blocks.

## Results

```text
npm run check:fix
pass: Formatting completed for checked files
pass: Found no warnings or lint errors in 64 files

composer ci:check
pass: All 131 files are correctly formatted
pass: Found no warnings or lint errors in 64 files
tsc --noEmit: passed
Pint: passed
PHPStan: passed, 0 errors
Pest: 652 passed, 4,167 assertions

composer audit
No security vulnerability advisories found.
```

The suite covers a 200-room create and 200-block cancel, mixed runs and the refusal cap, malformed inputs and dates, permissions and foreign IDs, archive and restore across block dates, and stable validation query counts as selections grow.

## Open

- The housekeeping board, bed status changes and the extra status fields come in phase 12.
- `room_statuses` has no `property_id`; a query for one property's statuses joins through `rooms`.
- The "a block cannot cover a night with a stay" check needs reservations. Add it to `CreateRoomBlock` and `UpdateRoomBlock` in phase 09 with the assigned-night service, under the same room lock.
- A day-use guard also needs `unit_day_uses`; add it with the reservations phase.

- Not checked: concurrent HTTP requests or the live frontend.
