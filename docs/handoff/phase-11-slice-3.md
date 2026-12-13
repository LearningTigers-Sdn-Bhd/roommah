# Phase 11 slice 3: Stay changes, room moves, cancellations, and reinstatement

Starting SHA: `49a4354` (Phase baseline: `7b7c08988863b6436aaf74e5cdcd75bb07d969be`)

## Built

- Decomposed estatell's 381-line `ChangeUnitDates` into focused components: `ArrivedEarlier`, `CarriedRooms`, `StayDatePlanData`, `StayDateChangePlan` (shared stateless calculation + SHA-256 staleness fingerprint for preview and execution), and `ChangeUnitDates` (198 lines).
- Built stay change and move Actions: `ChangeGroupDates` (all-or-nothing atomic group date change), `ExtendStay` (with missed-night catch-up for CheckedIn units), `ExtendDepartureTime` (late check-out with day-use overlap guard, fee & waiver), `MoveUnit` (first assignment without reason, reassignment with required reason, earlier nights & prices preserved, linked room-type validation, day-use room move), and `MoveUnitStay` (atomic date + room move for Timeline drag).
- Wired `CheckInEndedStay::ArrivingToday` to execute `ChangeUnitDates` + `CheckInAndCollect` atomically.
- Built cancellation, no-show, and reinstatement Actions & helpers: `ReleaseUnitRooms`, `RemoveUnpostedAddOns`, `AddNightlyAddOnRows`, `CancelUnit`, `CancelUnits`, `CancelUnitAndRefund` (atomic cancellation + refund rollback), `MarkNoShow`, and `ReinstateUnit` (rechecks availability under lock, recalculates rates preserving overrides, clears room/bed assignment, preserves historical fees so re-cancellation gets a fresh sequential key).
- Dispatched after-commit domain events: `StayRoomChanged`, `StayCancelled`, `StayNoShow`, and `StayReinstated`.
- Added thin controllers (`UnitStayChangeController`, `UnitCancellationController`), Form Requests, and routes in `routes/staff/front-desk.php`.

## Ported from estatell

| estatell file                                                                    | Roommah file                                                                                                        | Change                                                                                                                                         |
| -------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| `Actions/FrontDesk/ChangeUnitDates.php` (381 lines)                              | `Services/FrontDesk/{StayDateChangePlan,CarriedRooms,ArrivedEarlier}.php` + `Actions/FrontDesk/ChangeUnitDates.php` | Decomposed under 300 lines; shared preview/execution planner with SHA-256 staleness fingerprint; omitted package/boat/transfer sync (Phase 23) |
| `Actions/FrontDesk/ChangeGroupDates.php`                                         | `app/Actions/FrontDesk/ChangeGroupDates.php`                                                                        | Replaced manual `beginTransaction`/`rollBack` with `DB::transaction()`                                                                         |
| `Actions/FrontDesk/ExtendStay.php`                                               | `app/Actions/FrontDesk/ExtendStay.php`                                                                              | Atomic extension + `PostMissedNights` inside `DB::transaction()`                                                                               |
| `Actions/FrontDesk/ExtendDepartureTime.php`                                      | `app/Actions/FrontDesk/ExtendDepartureTime.php`                                                                     | Reuses `DayUseAvailability`, `UnitPolicyFeeQuote`, `PostUnitPolicyFee`                                                                         |
| `Actions/FrontDesk/MoveUnit.php`                                                 | `app/Actions/FrontDesk/MoveUnit.php`                                                                                | Property-scoped room/bed/type locking; dispatches `StayRoomChanged`                                                                            |
| `Actions/FrontDesk/MoveUnitStay.php`                                             | `app/Actions/FrontDesk/MoveUnitStay.php`                                                                            | Atomic date change + move inside `DB::transaction()`                                                                                           |
| `Actions/FrontDesk/CancelUnit.php`, `CancelUnits.php`, `CancelUnitAndRefund.php` | `app/Actions/FrontDesk/{CancelUnit,CancelUnits,CancelUnitAndRefund}.php`                                            | Eager-loads cancellation policy `steps`; uses `RefundHeldPayment` for atomic cancel-and-refund; omits facility/Curlec/webhook calls            |
| `Actions/FrontDesk/MarkNoShow.php`, `ReinstateUnit.php`                          | `app/Actions/FrontDesk/{MarkNoShow,ReinstateUnit}.php`                                                              | Property-scoped locking; dispatches `StayNoShow` / `StayReinstated`                                                                            |

## Left out

- Package stay-date pricing (`PackageStayDates`), boat/transfer sync, and facility booking cancellation (Phase 23).
- Online Curlec cancellation refund dispatch (Phase 16).
- Channel delivery and outgoing webhooks (Phases 15 and 21; domain events dispatched).

## Fixed while porting

| ID or new | Problem                                                                                                      | Fix                                                                                        | Test                                                         |
| --------- | ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------ |
| New       | `ChangeUnitDates` was 381 lines with duplicated preview logic                                                | Split `StayDateChangePlan` shared by preview and execution + SHA-256 fingerprint           | `tests/Feature/FrontDesk/StayChangesAndCancellationTest.php` |
| New       | `CancelUnit` / `UnitPolicyFeeQuote` could hit `LogicException` if cancellation `steps` were not eager-loaded | Eager-load `steps` on policy lookup and via `loadMissing('steps')` in `UnitPolicyFeeQuote` | `tests/Feature/FrontDesk/StayChangesAndCancellationTest.php` |

## Behavior changes

- None beyond deferred later-phase side effects (boats/transfers/facilities/webhooks).

## Frontend contract

| Form / Preview route                                                             | Route name                          | Fields and rules                                                                                                               | On success                  | On refusal                      | Permission                                  |
| -------------------------------------------------------------------------------- | ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | --------------------------- | ------------------------------- | ------------------------------------------- |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/dates/preview`  | `reservations.units.dates-preview`  | `arrival_date`, `departure_date`, optional `restriction_override_reason`                                                       | JSON `StayDatePlanData`     | JSON `{ refusal }`              | `reservations.view`, `reservations.manage`  |
| `PUT /p/{property:code}/reservations/{reservation}/units/{unit}/dates`           | `reservations.units.dates`          | `ChangeUnitDatesRequest` (`arrival_date`, `departure_date`, `do_not_charge`, `reason`, `expected_fee`, `expected_fingerprint`) | Redirect back with `status` | Redirect back with errors       | `reservations.view`, `reservations.manage`  |
| `PUT /p/{property:code}/reservations/{reservation}/dates`                        | `reservations.dates`                | `ChangeGroupDatesRequest` (`unit_ids[]`, `arrival_date?`, `departure_date`)                                                    | Redirect back with `status` | Redirect back with errors       | `reservations.view`, `reservations.manage`  |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/move`           | `reservations.units.move`           | `from_night`, `room_id` XOR `bed_id`, `reason?`                                                                                | Redirect back with `status` | Redirect back with `move` error | `reservations.view`, `reservations.manage`  |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/move-stay`      | `reservations.units.move-stay`      | `arrival_date`, `departure_date`, `room_id` XOR `bed_id`, `reason?`                                                            | Redirect back with `status` | Redirect back with errors       | `reservations.view`, `reservations.manage`  |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/late-check-out` | `reservations.units.late-check-out` | `new_time` (`H:i`), `do_not_charge`, `reason?`, `expected_fee?`                                                                | Redirect back with `status` | Redirect back with errors       | `reservations.view`, `front-desk.check-out` |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/cancel`         | `reservations.units.cancel`         | `UnitPolicyActionRequest` (`do_not_charge`, `reason`, `expected_fee`, `remove_add_ons`, `refund_amount`, `idempotency_key`)    | Redirect back with `status` | Redirect back with errors       | `reservations.view`, `reservations.manage`  |
| `POST /p/{property:code}/reservations/{reservation}/cancel`                      | `reservations.cancel`               | `UnitPolicyActionRequest` (`unit_ids[]`, `expected_fees[]`, `do_not_charge`, `reason`, `remove_add_ons`)                       | Redirect back with `status` | Redirect back with errors       | `reservations.view`, `reservations.manage`  |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/no-show`        | `reservations.units.no-show`        | `UnitPolicyActionRequest`                                                                                                      | Redirect back with `status` | Redirect back with errors       | `reservations.view`, `reservations.manage`  |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/reinstate`      | `reservations.units.reinstate`      | `reason` (required, string, max 500)                                                                                           | Redirect back with `status` | Redirect back with errors       | `reservations.view`, `reservations.manage`  |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test tests/Feature/FrontDesk/StayChangesAndCancellationTest.php --compact
Tests: 5 passed (48 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for Slice 3. Slice 4 implements atomic group check-out, pooled payments, group receipts, and the remaining SEC-14 `CheckOutGroup` security fix.
