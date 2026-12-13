# Phase 12 slice 3: Housekeeping board and cleaning operations

## Built

- Added housekeeping permissions (`housekeeping.view`, `housekeeping.update`, `housekeeping.inspect`, `housekeeping.edit-times`) to `PermissionEnum` and mapped defaults on `DefaultRoleEnum` (`Owner`, `Manager`, `FrontDesk`, `Housekeeping`), synced for existing properties via `SyncPermissions`.
- Created migration `database/migrations/2026_12_13_120003_create_housekeeping_tables.php`:
    - Added `assigned_to`, `is_priority`, `do_not_disturb_on`, `needs_maintenance`, and `remark` columns + indexes to `room_statuses`.
    - Created `room_cleanings` with `finished_at IS NULL OR finished_at >= started_at` CHECK constraint, partial unique index `room_cleanings_one_open` (`WHERE finished_at IS NULL`), and `(property_id, date)` / `(room_id, date)` indexes.
- Implemented `HousekeepingRefusal`, `HousekeepingStay`, and `HousekeepingBulkAction` enums, `RoomCleaning` model + factory, updated `RoomStatus`, and registered `room_cleaning` morph map & property-scoped route binding in `StayOperationsServiceProvider`.
- Implemented services: `HousekeepingDate` (`CurrentBusinessDate` with `PropertyToday` fallback), `RoomOutOfService`, `HousekeepingStaff` (active property staff validation), `HousekeepingBoardBuilder` + `HousekeepingRowBuilder` (fixed O(1) queries, server-side privacy guarantee), and `HousekeepingPrintPdf` + `resources/views/pdf/housekeeping-board.blade.php` via `SafePdfFactory`.
- Implemented Actions: `SyncDormRoomStatus`, `UpdateHousekeepingRoomStatus`, `UpdateBedStatus`, `AssignHousekeeper`, `SetRoomPriority`, `SetDoNotDisturb`, `SetNeedsMaintenance`, `SetRoomRemark`, `StartRoomCleaning`, `FinishRoomCleaning`, `SaveRoomCleaning`, `DeleteRoomCleaning`, and `BulkUpdateRooms` (with partial-failure reporting).
- Integrated with Front Desk:
    - Updated `CheckOutUnit::markRoomAfterCheckOut` so dorm bed checkouts resolve `room_id` from `bed_id`, dirty only the departing bed, preserve the shared-dorm occupied room dirty rule, and synchronize dorm summary room status without creating any duplicate dirtying mechanism.
    - Replaced hardcoded `'do_not_disturb' => false` in `StayViewQuery` with real property-scoped, business-date-aware `do_not_disturb_on` evaluation.
- Wired controllers (`HousekeepingBoardController`, `HousekeepingOperationsController`, `RoomCleaningController`), Form Requests, and `routes/staff/housekeeping.php`.

## Ported from estatell

| estatell file                                                                                                                                                                                                                                                     | Roommah file                                                                                                                                               | Change                                                                                                                                 |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Actions/Housekeeping/{AssignHousekeeper,BulkUpdateRooms,DeleteRoomCleaning,FinishRoomCleaning,SaveRoomCleaning,SetDoNotDisturb,SetNeedsMaintenance,SetRoomPriority,SetRoomRemark,StartRoomCleaning,SyncDormRoomStatus,UpdateBedStatus,UpdateRoomStatus}.php` | `app/Actions/Housekeeping/*.php`                                                                                                                           | Strict types, property-scoped activity logs, team-aware inspect permission check, PostgreSQL partial unique index concurrency handling |
| `app/Services/Housekeeping/{HousekeepingBoardBuilder,HousekeepingDate,HousekeepingStaff,RoomOutOfService}.php`                                                                                                                                                    | `app/Services/Housekeeping/{HousekeepingBoardBuilder,HousekeepingRowBuilder,HousekeepingDate,HousekeepingStaff,RoomOutOfService,HousekeepingPrintPdf}.php` | Split board builder under 300 lines; privacy-hardened O(1) queries; PDF via `SafePdfFactory`                                           |
| `app/Http/Controllers/Housekeeping/*.php`                                                                                                                                                                                                                         | `app/Http/Controllers/Housekeeping/{HousekeepingBoard,HousekeepingOperations,RoomCleaning}Controller.php`                                                  | Thin final controllers `<= 7` methods each                                                                                             |

## Left out

- Housekeeping notification triggers (`NotifyHousekeepingStaff`) — deferred to notification/reporting expansion.
- Spreadsheet CSV/Excel export — deferred to Phase 14 Reports (PDF task sheet shipped here).

## Fixed while porting

| ID or new | Problem                                                                                                                                    | Fix                                                                                                                           | Test                                                                                                                  |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| New       | `CheckOutUnit::markRoomAfterCheckOut` returned early when `room_id` was null on dorm-bed `unit_nights`, leaving dorm bed status un-dirtied | Resolved `room_id` from `bed_id` and synced dorm room summary from active beds while keeping occupied shared dorm rooms Dirty | `tests/Feature/Housekeeping/HousekeepingIntegrationTest.php`, `tests/Feature/FrontDesk/CheckOutAndSettlementTest.php` |
| New       | `StayViewQuery` hardcoded `do_not_disturb => false`                                                                                        | Evaluated `room_statuses.do_not_disturb_on` against active property business date                                             | `tests/Feature/Housekeeping/HousekeepingBoardTest.php`                                                                |
| New       | Direct Action calls for `Inspected` could miss Spatie property team context                                                                | Evaluated `housekeeping.inspect` inside property team context (`try/finally`)                                                 | `tests/Feature/Housekeeping/HousekeepingBoardTest.php`                                                                |

## Behavior changes

- None. Room status transitions (`Dirty -> Clean -> Inspected`, any -> `Dirty`), dorm bed summary rules, cleaning times, DND business-date rollover, and privacy boundaries match pinned estatell `352deaf75`.

## Frontend contract

| Method and URL                                                                            | Route name                                             | Response / Props                                                                                                      | Permission                                                       |
| ----------------------------------------------------------------------------------------- | ------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| `GET /p/{property:code}/housekeeping`                                                     | `housekeeping.index`                                   | Inertia `housekeeping/index`: `board` (`date`, `counts`, `rooms`), `staff`, `canUpdate`, `canInspect`, `canEditTimes` | `housekeeping.view`                                              |
| `GET /p/{property:code}/housekeeping/print.pdf`                                           | `housekeeping.print`                                   | `application/pdf` landscape task sheet                                                                                | `housekeeping.view`                                              |
| `PUT /p/{property:code}/housekeeping/rooms/{room}/status`                                 | `housekeeping.rooms.status`                            | JSON `{ status }` or 422 `{ error, code }`                                                                            | `housekeeping.update` (+ `housekeeping.inspect` for `inspected`) |
| `PUT /p/{property:code}/housekeeping/rooms/{room}/beds/{bed}/status`                      | `housekeeping.rooms.beds.status`                       | JSON `{ status }` or 422 `{ error, code }`                                                                            | `housekeeping.update` (+ `housekeeping.inspect` for `inspected`) |
| `PUT /p/{property:code}/housekeeping/rooms/{room}/assign`                                 | `housekeeping.rooms.assign`                            | JSON `{ assigned_to }`                                                                                                | `housekeeping.update`                                            |
| `PUT /p/{property:code}/housekeeping/rooms/{room}/{priority,dnd,maintenance,remark}`      | `housekeeping.rooms.{priority,dnd,maintenance,remark}` | JSON updated flag/remark                                                                                              | `housekeeping.update`                                            |
| `POST /p/{property:code}/housekeeping/rooms/bulk`                                         | `housekeeping.rooms.bulk`                              | JSON `{ updated, failed }`                                                                                            | `housekeeping.update`                                            |
| `POST /p/{property:code}/housekeeping/rooms/{room}/cleanings/{start,finish}`              | `housekeeping.rooms.cleanings.{start,finish}`          | JSON `{ started/finished: true }`                                                                                     | `housekeeping.update`                                            |
| `POST/PUT/DELETE /p/{property:code}/housekeeping/rooms/{room}/cleanings[/{roomCleaning}]` | `housekeeping.rooms.cleanings.{store,update,destroy}`  | JSON `{ saved/deleted: true }`                                                                                        | `housekeeping.edit-times`                                        |

## Audit corrections

- A desk user starting cleaning can omit `housekeeper_id` when a room already has an assignee. Otherwise select a housekeeper. Cleaners start as themselves.
- Times without an offset use the property zone. Explicit offsets are honored. Printed times are local. Adding a finish time to a new or open record advances Dirty to Clean. Editing an already completed record leaves the status alone.
- Bed-only stays now appear under the correct dorm. Bed updates and checkout lock the room before recomputing the summary from active beds. Checkout keeps the shared room dirty while another guest remains, even if automatic cleaning applies to the departing bed.
- Room and bed guest names are null without `guests.view`, including in the print sheet.

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
{"tool":"pest","result":"passed","tests":950,"passed":950,"assertions":8491,"duration_ms":27884}

composer audit
No security vulnerability advisories found.

npm run check:fix
pass: Found no warnings or lint errors in 64 files
```

Query-count & privacy evidence:

- `HousekeepingBoardTest`: Board query count is identical with 2 rooms vs 12 rooms (fixed O(1)).
- `HousekeepingBoardTest`: Recursive privacy assertions verified zero financial or guest contact/PII keys or values in Housekeeping board props.

## Open

- Slice 4 implements Guest Requests (`guest_requests`), lifecycle transitions, closed-business-date reopen refusal, elapsed resolution timing & metrics, post-commit notifications, reservation/dashboard integration, and housekeeping privacy enforcement.
