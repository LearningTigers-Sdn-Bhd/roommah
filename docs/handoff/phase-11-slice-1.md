# Phase 11 slice 1: Room assignment and check-in

Starting SHA: `7b7c08988863b6436aaf74e5cdcd75bb07d969be` (`7b7c089`)

## Built

- Added `database/migrations/2026_12_13_010001_add_front_desk_columns_to_property_settings_table.php` adding `security_deposit_amount` (`decimal(12,2)` with non-negative CHECK constraint) and `auto_clean_on_check_out` (`boolean`) to `property_settings`.
- Added the 7 `front-desk.*` permissions to `PermissionEnum` and granted defaults on `DefaultRoleEnum` (`Owner`, `Manager`, `FrontDesk`).
- Added `App\Services\Catalogues\CheckInTaxRule`, `App\Services\Reservations\UnitNationality`, and `App\Actions\Folio\PostDayUseBlock` (via `StayLedgerRepository::dayUseBlockForUnit`).
- Built FrontDesk check-in services and contracts: `StayDay` (pending vs overdue night audit), `EndedStayCheckIn`, `AuditPendingNotice`, `CheckInChargeSummary`, `CheckInCollection`, `WalkInPayment`, `UndoCheckInRule`, `CheckInGuards`, `FrontDeskRefusals`, `UnitCheckInPreview`, `CheckInAllPreview`, `UndoCheckInPreview`, plus extension contracts `RegistrationCardRequirement` (Phase 12) and `CompanyCreditCheck` (Phase 19) bound in `FrontDeskServiceProvider`.
- Built FrontDesk check-in Actions: `AutoAssignRooms`, `AutoAssignBookedUnit`, `CheckInPostings`, `CheckInUnit`, `CheckInAndCollect`, `CheckInAllUnits`, `CheckInEndedStay`, `CheckInWalkIn`, and `UndoCheckIn`.
- Added thin controllers (`UnitCheckInController`, `UnitAssignmentController`, `WalkInController`), Form Requests, and routes in `routes/staff/front-desk.php`.
- Dispatched after-commit events `StayCheckedIn`, `StayCheckInUndone`, and `StayCheckedOut`.

## Ported from estatell

| estatell file                                                    | Roommah file                                                                           | Change                                                                                                               |
| ---------------------------------------------------------------- | -------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `Actions/FrontDesk/AutoAssignRooms.php`                          | `app/Actions/FrontDesk/AutoAssignRooms.php`                                            | Scoped by `property_id`; omitted `door_locks` join (Phase 18)                                                        |
| `Actions/FrontDesk/AutoAssignBookedUnit.php`                     | `app/Actions/FrontDesk/AutoAssignBookedUnit.php`                                       | Preserved auto-assign setting & Confirmed overnight check                                                            |
| `Actions/FrontDesk/CheckInUnit.php`                              | `app/Actions/FrontDesk/CheckInUnit.php`                                                | Split `CheckInGuards` & `CheckInPostings` (<=8 deps); omitted kiosk/webhook direct calls; dispatches `StayCheckedIn` |
| `Actions/FrontDesk/CheckInAndCollect.php`                        | `app/Actions/FrontDesk/CheckInAndCollect.php`                                          | Added lock on unit & optional `expectedTotal` stale-amount guard                                                     |
| `Actions/FrontDesk/CheckInAllUnits.php`                          | `app/Actions/FrontDesk/CheckInAllUnits.php`                                            | Preserved per-unit atomic transactions & keyed idempotency                                                           |
| `Actions/FrontDesk/CheckInEndedStay.php`                         | `app/Actions/FrontDesk/CheckInEndedStay.php`                                           | `ArrivedLastNight` active; `ArrivingToday` wired in Slice 3 once `ChangeUnitDates` lands                             |
| `Actions/FrontDesk/CheckInWalkIn.php`                            | `app/Actions/FrontDesk/CheckInWalkIn.php`                                              | Preserved atomic booking + check-in + expected-total check; already-checked-out day-use wired in Slice 2             |
| `Actions/FrontDesk/UndoCheckIn.php`                              | `app/Actions/FrontDesk/UndoCheckIn.php`                                                | Preserved same-business-date and no-posted-night guards; dispatches `StayCheckInUndone`                              |
| `Services/FrontDesk/CheckInCollection.php` (392 lines)           | `app/Services/FrontDesk/{CheckInCollection,CheckInChargeSummary}.php`                  | Split under 300 lines; property-scoped folio/payment queries                                                         |
| `Services/Reservations/UnitActionPreview.php` (check-in methods) | `app/Services/FrontDesk/{UnitCheckInPreview,CheckInAllPreview,UndoCheckInPreview}.php` | Split into focused preview services under 300 lines                                                                  |
| `Actions/Folio/PostDayUseBlock.php`                              | `app/Actions/Folio/PostDayUseBlock.php`                                                | Property-scoped idempotency & Level-5 `BillableUnit`/`StayLedgerRepository` boundary                                 |

## Left out

- Door-lock prioritization in `AutoAssignRooms` (Phase 18).
- Registration card enforcement (`RegistrationCardRequirement` contract bound to `NullRegistrationCardRequirement` until Phase 12).
- Company credit-limit enforcement (`CompanyCreditCheck` contract bound to `NullCompanyCreditCheck` until Phase 19).
- Welcome messages, kiosk announcements, and webhooks (deferred to Phases 18, 21, 25; `StayCheckedIn`/`StayCheckInUndone` events dispatched).
- Audit correction — The existing CSV preview returns `past_in_house` or `past_checked_out` for arrivals from the first business date through yesterday, based on departure relative to the current business date. Arrivals on or after the current business date remain bookings. A past stay needs an explicit room and the same outcome across its group.
- Confirmation also needs `folio.manual` and a nonblank `reason` for past stays. Missing access returns 403 (`past_stay_forbidden`). A missing reason returns 422 (`past_stay_reason_required`). Check-in posts missed nights on the open date. Historical checkout leaves the folio for reconciliation and sends no checkout email. A refusal rolls back the whole file.
- Earlier arrivals still return `legacy_stay_ingestion`. Phase 20 covers go-live, but its current scope does not specify migrating old folios. Keep pre-go-live history and old-system deposits blocked until migration and reconciliation rules exist.
- A refused check-in now rolls back any automatic assignment.

## Fixed while porting

| ID or new | Problem                                                                                | Fix                                                               | Test                                                   |
| --------- | -------------------------------------------------------------------------------------- | ----------------------------------------------------------------- | ------------------------------------------------------ |
| New       | `UndoCheckInRule::hasPostedNight()` queried `folio_lines` without `property_id` filter | Scoped `FolioLine` lookup by `property_id`                        | `tests/Feature/FrontDesk/CheckInAndAssignmentTest.php` |
| New       | `WalkInPayment::preview()` used manual `DB::beginTransaction()`/`rollBack()`           | Replaced with `DB::transaction()` + controlled rollback exception | `tests/Feature/FrontDesk/CheckInAndAssignmentTest.php` |
| New       | `CheckInAndCollect` accepted payment without optional stale-total check                | Added `expectedTotal` verification under lock (`amount_changed`)  | `tests/Feature/FrontDesk/CheckInAndAssignmentTest.php` |

## Behavior changes

- `CheckInEndedStay` with `EndedStayChoice::ArrivingToday` is wired in Slice 3 once `ChangeUnitDates` is implemented.
- `CheckInWalkIn` already-checked-out day-use support is wired in Slice 2 once `CheckOutUnit` is implemented.

## Frontend contract

| Form / Preview route                                                                    | Route name                                 | Fields and rules                                                                                                                                      | On success                                    | On refusal                             | Permission                                      |
| --------------------------------------------------------------------------------------- | ------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------- | -------------------------------------- | ----------------------------------------------- |
| `POST /p/{property:code}/reservations/walk-in/payment`                                  | `reservations.walk-in-payment`             | `StoreWalkInRequest` booking + payment fields                                                                                                         | JSON `{ payment: WalkInPaymentData }`         | 422 `{ errors }`                       | `reservations.manage`, `payment.record`         |
| `POST /p/{property:code}/reservations/walk-in`                                          | `reservations.store-walk-in`               | `StoreWalkInRequest`                                                                                                                                  | Redirect to `reservations.show` with `status` | Redirect back with errors              | `reservations.manage`, `front-desk.check-in`    |
| `POST /p/{property:code}/reservations/{reservation}/check-in-all/preview`               | `reservations.check-in-all-preview`        | None                                                                                                                                                  | JSON `CheckInAllPreviewData`                  | JSON with `error`                      | `reservations.view`, `front-desk.check-in`      |
| `POST /p/{property:code}/reservations/{reservation}/check-in-all`                       | `reservations.check-in-all`                | `unit_ids[]`, optional `collect_now`, `ended_stay_choice`, `arrived_at`                                                                               | Redirect back with `status`                   | Redirect back with `units.{id}` errors | `reservations.view`, `front-desk.check-in`      |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/assign`                | `reservations.units.assign`                | `room_id` XOR `bed_id` (property-scoped)                                                                                                              | Redirect back with `status`                   | Redirect back with `assignment` error  | `reservations.view`, `reservations.manage`      |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/auto-assign`           | `reservations.units.auto-assign`           | None                                                                                                                                                  | Redirect back with `status`                   | Redirect back with `assignment` error  | `reservations.view`, `reservations.manage`      |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/check-in/preview`      | `reservations.units.check-in-preview`      | None                                                                                                                                                  | JSON `UnitCheckInPreviewData`                 | JSON with `error`                      | `reservations.view`, `front-desk.check-in`      |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/check-in`              | `reservations.units.check-in`              | `CheckInUnitRequest` (`nationality_code`, `collect_now`, `payment_method_id`, `idempotency_key`, `expected_total`, `ended_stay_choice`, `arrived_at`) | Redirect back with `status`                   | Redirect back with field errors        | `reservations.view`, `front-desk.check-in`      |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/undo-check-in/preview` | `reservations.units.undo-check-in-preview` | None                                                                                                                                                  | JSON `UnitUndoPreviewData`                    | JSON `{ allowed: false, error }`       | `reservations.view`, `front-desk.undo-check-in` |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/undo-check-in`         | `reservations.units.undo-check-in`         | `reason` (required, string, max 500)                                                                                                                  | Redirect back with `status`                   | Redirect back with field errors        | `reservations.view`, `front-desk.undo-check-in` |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests: 878 passed (6593 assertions)

composer audit
No security vulnerability advisories found.

npm run check:fix
pass: Formatting completed for checked files
pass: Found no warnings or lint errors in 64 files
```

## Open

- None for Slice 1. Slice 2 implements check-out, settlement, housekeeping status updates, undo check-out, and check-out emails.
