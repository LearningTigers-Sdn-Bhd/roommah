# Phase 08 slice 3: Ledger engine and guest guards

## Built

- Built `CreateFolio` (Unit, Master, and ThirdParty folios using `NextDocumentNumber`, cross-property payer validation, and value-free activity logging).
- Built `OpenBusinessDate` to resolve and lock (`lockForUpdate()`) the property's currently open `business_dates` row inside ledger write transactions, protecting against concurrent night-audit closes.
- Built `PostFolioCharge`, `PostCharge`, and `ReverseLine` with Brick `Money`/`BigDecimal` arithmetic, shared `posting_group` UUIDs per atomic write group, property-scoped idempotency (`property_id` + `idempotency_key`) with concurrent same-key replay handling, recursive descendant reversals across folios, and append-only ledger enforcement.
- Built `FolioBalance` (`forFolio`, `forReservations`, `guestHasOpenBalance`), `FolioRouter` (specificity precedence: code > category > all, unit-specific over all-units, `$follows` fallback, no silent fallback on closed target), `CollectedTaxPayer`, and `ServiceDateRange`.
- Wired Phase 07 `AnonymizeGuest` and `MergeGuests` guards through `GuestPrivacyGuard` (`GuestInHouse` + `FolioBalance`) and `GuestMergeRepoint` (`RepointGuestReservations` + `RepointGuestFolios`), keeping `Guests` (L3) and `Folio` (L5) free of upward module dependencies.
- Added feature and concurrency tests in `tests/Feature/Folio/LedgerEngineTest.php` and `tests/Feature/Folio/GuestLedgerGuardsTest.php`.

## Ported from estatell

| estatell file                                                                                                                                     | Roommah file                            | Change                                                                                                                                                                                                                                     |
| ------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `app/Actions/Folio/CreateFolio.php`                                                                                                               | `app/Actions/Folio/CreateFolio.php`     | Accepts `BillableReservation`/`BillableUnit` contracts; validates payer company belongs to the reservation's property; sets `Activity::$property_id`.                                                                                      |
| `app/Actions/Folio/PostFolioCharge.php`                                                                                                           | `app/Actions/Folio/PostFolioCharge.php` | Sets `property_id` and shared `posting_group` UUID on every line written in one group; omitted `manual_batch_id` and `migrated` until later phases.                                                                                        |
| `app/Actions/Folio/PostCharge.php`                                                                                                                | `app/Actions/Folio/PostCharge.php`      | Uses `OpenBusinessDate::lockForProperty()`, property-scoped idempotency lookup, `BigDecimal` positive-amount check (no `(float)` cast), `UniqueConstraintViolationException` concurrent-replay catch, and `StayLedgerRepository` contract. |
| `app/Actions/Folio/ReverseLine.php`                                                                                                               | `app/Actions/Folio/ReverseLine.php`     | Removed POS branch (`forPos` / `PosFolioLinkGuard`); locks all affected folios (parent + descendant folios) in ascending ID order; locks open business date; shares one `posting_group` UUID across parent and descendant reversals.       |
| `app/Actions/Folio/PostingResult.php`, `app/Data/Folio/NewChargeData.php`, `app/Services/Folio/QuotedDiscount.php`                                | Same paths                              | `final readonly`, strict types, trimmed unused later-phase refusal constants.                                                                                                                                                              |
| `app/Services/Folio/FolioBalance.php`, `FolioRouter.php`, `CollectedTaxPayer.php`, `ServiceDateRange.php`                                         | Same paths                              | Property-scoped `FolioBalance` queries; `FolioRouter` excludes voided unit folios; contract-based `BillableUnit`/`BillableReservation` parameters to keep `Folio` (L5) acyclic.                                                            |
| `app/Actions/Folio/RepointGuestFolios.php`, `app/Actions/Reservations/RepointGuestReservations.php`, `app/Services/Reservations/GuestInHouse.php` | Same paths                              | Scoped repoint updates by `property_id`; wired into `MergeGuests` and `AnonymizeGuest` via `GuestMergeRepoint` and `GuestPrivacyGuard` contracts.                                                                                          |

## Left out

- `TransferLines`, `CloseFolio`, `ReopenFolio`, `CloseSettledUnitFolio`, `MoveFolioCredit`, `ApplyDiscount`/`RemoveDiscount`, `PostManualBatch`, `SplitLine`, `EditLine`, `FolioStatement`, and folio HTTP routes/pages (Phase 10).
- Payment recording/refunds/surcharges (Phase 10), city ledger/AR invoices (Phase 19), e-invoice locks (Phase 21), and POS guards (cut list).

## `09-folio-test-cases.md` coverage

| Case IDs                      | Status in Phase 08 Slice 3                                     | Notes                                                                                                                                        |
| ----------------------------- | -------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| A3, A4, A5, A7                | Covered in `LedgerEngineTest.php`                              | MasterPays, MasterPaysAll, EachPays, and ThirdParty routing precedence verified                                                              |
| C12                           | Covered in `LedgerEngineTest.php`                              | Payment-owned lines refused by `ReverseLine` (`payment_line`)                                                                                |
| D1, D2, D3, D5                | Covered in `LedgerEngineTest.php`                              | Collected tourism tax split onto unit folio vs company folio, SST stays with room, reversing room reverses child tax on unit folio to `0.00` |
| F1, F6, F7                    | Covered in `LedgerEngineTest.php` + `StayLedgerSchemaTest.php` | Post + reverse + second-reverse refusal, DB trigger blocks UPDATE/DELETE, same-key replay + concurrent two-connection same-key posting       |
| A1, A2, A6, A8–A14, F2–F5, F8 | Deferred to Phases 09/10/11                                     | Depend on `TransferLines`, `CloseFolio`, `ReopenFolio`, `MoveCharges`, `ApplyDiscount`, `PostManualBatch`, folio pages, or FrontDesk         |
| B1–B13                        | Deferred to Phase 19                                           | City ledger, AR invoices, credit notes, company credit control                                                                               |
| C1–C11                        | Deferred to Phase 10                                           | Payment recording, split payments, refunds, voids, card surcharges, OTA payments                                                             |
| D4, D6–D9                     | Deferred to Phases 11/12/15/19                                 | Agent payment schedules, check-in collection, payment proofs, OTA jetty fee                                                                  |
| E1–E9                         | E7 and the replay part of E8 covered in Slice 4   | The remaining stay changes and checkout workflow belong to Phases 09 and 11                                                                                           |

## Fixed while porting

| ID or new | Problem                                                                                                                           | Fix                                                                                                                       | Test                                       |
| --------- | --------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------ |
| SEC-14    | estatell idempotency lookups had no `property_id` filter and `folio_lines` had no `posting_group`                                 | Scoped every idempotency lookup by `property_id` and assigned a shared `posting_group` UUID per write group               | `tests/Feature/Folio/LedgerEngineTest.php` |
| New       | `PostCharge` used `(float) $data->unitAmount <= 0`                                                                                | Replaced with `BigDecimal::of($data->unitAmount)->isPositive()`                                                           | `app/Actions/Folio/PostCharge.php`         |
| New       | `PostCharge` and `ReverseLine` read `CurrentBusinessDate` without locking the open `business_dates` row                           | Added `OpenBusinessDate::lockForProperty()` (`status = 'open'` + `lockForUpdate()`) inside every ledger write transaction | `tests/Feature/Folio/LedgerEngineTest.php` |
| New       | `ReverseLine` only locked the parent line's folio, leaving a child line's folio unlocked when collected taxes split across folios | Collect and lock all affected folios in ascending ID order before validation                                              | `tests/Feature/Folio/LedgerEngineTest.php` |

## Behavior changes

- `PostCharge` and `ReverseLine` require an `Open` business date locked for update (closing the business date refuses new postings and reversals with `no_business_date`).
- `AnonymizeGuest` now refuses checked-in occupants and guests with non-zero balances on non-voided folios in their property.
- `MergeGuests` now repoints `reservations.booker_guest_id`, `unit_guests.guest_id` (deduplicating shared units), and `folios.payer_guest_id`, and records those counts in the `guest.merged` activity log.

## Frontend contract

None (backend ledger engine slice; no routes or Inertia pages).

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    798 passed (5687 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice. Room charge and scheduled add-on posting follow in Slice 4.
