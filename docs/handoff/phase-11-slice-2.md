# Phase 11 slice 2: Check-out, settlement, and reversal

Starting SHA: `6995793` (Phase baseline: `7b7c08988863b6436aaf74e5cdcd75bb07d969be`)

## Built

- Built shared live checkout settlement and refund-pool services: `IncomingScheduledCharges`, `CheckOutRefundPool`, `CheckOutSettlement` (with SHA-256 staleness fingerprint, Master/ThirdParty balance visibility, cross-room balance shares), `PendingNightQuote`, `EarlyCheckOutRule`, `UnpostedAddOnsAfter`, `DamageChargeItem`, `UnitPolicyFeeQuote`, `CheckOutAsDayUseQuote`, `UndoCheckOutRule` (checking `UnitNight`, `UnitDayUse`, `RoomBlock`, and `FolioLock`), `UnitCheckOutPreview`, and `UndoCheckOutPreview`.
- Built atomic checkout Actions using `DB::transaction()` and `UnitStayRefused`: `PostPendingNight`, `PostUnitPolicyFee`, `ProcessEarlyDeparture`, `CheckOutUnit`, `CheckOutAndRefund`, `EarlyCheckOut`, `CheckOutAsDayUse`, `UndoCheckOut`, and `SendStayCheckOutEmail`.
- Added `StayDatesChanged` after-commit event, `StayCheckedOutThanksNotification`, and `SendStayCheckOutEmailJob` (`ShouldBeUnique`, `ShouldQueue`, `afterCommit()`).
- Added `UnitCheckOutController` (7 methods), `CheckOutUnitRequest`, `CheckOutAsDayUseRequest`, and routes in `routes/staff/front-desk.php`.

## Ported from estatell

| estatell file                                           | Roommah file                                                         | Change                                                                                                                                                                                                  |
| ------------------------------------------------------- | -------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Services/FrontDesk/CheckOutSettlement.php` (378 lines) | `app/Services/FrontDesk/{CheckOutSettlement,CheckOutRefundPool}.php` | Split under 300 lines; property-scoped queries; added SHA-256 staleness fingerprint & Master/ThirdParty balance fields                                                                                  |
| `Actions/FrontDesk/CheckOutUnit.php`                    | `app/Actions/FrontDesk/CheckOutUnit.php`                             | Uses `CloseFolio` (issuing fresh invoice numbers); respects `auto_clean_on_check_out` & shared dorm room occupancy; queues `SendStayCheckOutEmailJob` after commit; omitted Curlec/webhook direct calls |
| `Actions/FrontDesk/CheckOutAndRefund.php`               | `app/Actions/FrontDesk/CheckOutAndRefund.php`                        | Replaced manual `beginTransaction`/`rollBack` with `DB::transaction()`; added `expectedFingerprint` stale check                                                                                         |
| `Actions/FrontDesk/EarlyCheckOut.php`                   | `app/Actions/FrontDesk/EarlyCheckOut.php`                            | Atomic `ProcessEarlyDeparture` + `CheckOutAndRefund` in one `DB::transaction()`                                                                                                                         |
| `Actions/FrontDesk/CheckOutAsDayUse.php`                | `app/Actions/FrontDesk/CheckOutAsDayUse.php`                         | Reuses `PostDayUseBlock` and `CheckOutAndRefund`; omitted boats/transfers sync (Phase 23)                                                                                                               |
| `Actions/FrontDesk/UndoCheckOut.php`                    | `app/Actions/FrontDesk/UndoCheckOut.php`                             | Locks unit & room type; checks `RoomBlock` in addition to `UnitNight`/`UnitDayUse`; enforces `FolioLock` via `ReopenFolio`                                                                              |
| `Actions/FrontDesk/SendStayCheckOutEmail.php`           | `app/Actions/FrontDesk/SendStayCheckOutEmail.php`                    | Deduplicated via cache + unique job; omitted Concierge token link (Phase 18)                                                                                                                            |

## Left out

- Online Curlec refund pending-ledger calculation (Phase 16).
- City-ledger AR invoice lock check on `UndoCheckOutRule` (Phase 19).
- Real E-Invoice `FolioLock` implementation (Phase 21; contract `FolioLock` enforced and tested).
- Concierge stay-page link in checkout email (Phase 18).
- Boats and transport sync on early departure / day-use conversion (Phase 23).

## Fixed while porting

| ID or new | Problem                                                                         | Fix                                                              | Test                                                    |
| --------- | ------------------------------------------------------------------------------- | ---------------------------------------------------------------- | ------------------------------------------------------- |
| New       | `UndoCheckOutRule` checked `UnitNight`/`UnitDayUse` but not active `RoomBlock`s | Added active `RoomBlock` check under lock                        | `tests/Feature/FrontDesk/CheckOutAndSettlementTest.php` |
| New       | Manual `DB::beginTransaction()`/`rollBack()` across checkout Actions            | Replaced with `DB::transaction()` + `UnitStayRefused`            | `tests/Feature/FrontDesk/CheckOutAndSettlementTest.php` |
| New       | `CheckOutAndRefund` lacked stale-preview fingerprint check                      | Added SHA-256 fingerprint verified under lock (`amount_changed`) | `tests/Feature/FrontDesk/CheckOutAndSettlementTest.php` |

## Behavior changes

- Reclosing a folio after `UndoCheckOut` issues a fresh invoice number and retains all previous `FolioInvoiceIssue` records (per Phase 10 spec).

## Frontend contract

| Form / Preview route                                                                           | Route name                                        | Fields and rules                                                                                                                           | On success                         | On refusal                       | Permission                                                         |
| ---------------------------------------------------------------------------------------------- | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------- | -------------------------------- | ------------------------------------------------------------------ |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/check-out/preview`            | `reservations.units.check-out-preview`            | `left_yesterday?` (bool)                                                                                                                   | JSON `UnitCheckOutPreviewData`     | JSON with `error`                | `reservations.view`, `front-desk.check-out`                        |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/check-out`                    | `reservations.units.check-out`                    | `CheckOutUnitRequest` (`collect_amount`, `payment_method_id`, `refund_amount`, `damage_amount`, `idempotency_key`, `expected_fingerprint`) | Redirect back with `status`        | Redirect back with field errors  | `reservations.view`, `front-desk.check-out`                        |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/early-check-out`              | `reservations.units.early-check-out`              | `CheckOutUnitRequest` + `do_not_charge`, `reason`, `expected_fee`, `left_yesterday`                                                        | Redirect back with `status`        | Redirect back with field errors  | `reservations.view`, `front-desk.check-out`, `reservations.manage` |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/check-out-as-day-use/preview` | `reservations.units.check-out-as-day-use.preview` | `CheckOutAsDayUseRequest`                                                                                                                  | JSON `CheckOutAsDayUsePreviewData` | JSON `{ refusal }`               | `reservations.view`, `front-desk.check-out`, `reservations.manage` |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/check-out-as-day-use`         | `reservations.units.check-out-as-day-use`         | `CheckOutAsDayUseRequest`                                                                                                                  | Redirect back with `status`        | Redirect back with field errors  | `reservations.view`, `front-desk.check-out`, `reservations.manage` |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/undo-check-out/preview`       | `reservations.units.undo-check-out-preview`       | None                                                                                                                                       | JSON `UnitUndoPreviewData`         | JSON `{ allowed: false, error }` | `reservations.view`, `front-desk.undo-check-out`                   |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/undo-check-out`               | `reservations.units.undo-check-out`               | `reason` (required, string, max 500)                                                                                                       | Redirect back with `status`        | Redirect back with field errors  | `reservations.view`, `front-desk.undo-check-out`                   |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test tests/Feature/FrontDesk/CheckOutAndSettlementTest.php --compact
Tests: 5 passed (56 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for Slice 2. Slice 3 implements stay date changes, room moves, late checkout, cancellation, no-show, and reinstatement.
