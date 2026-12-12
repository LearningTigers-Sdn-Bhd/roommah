# Phase 10 slice 1: Folio statement, charge operations, and projected booking summary

Starting SHA: `80d6ca40d34a2df94dd52fe73a6a13a17377a7ed`

## Built

- Added all 14 Folio and Payments staff permissions to `PermissionEnum` and mapped them in `DefaultRoleEnum`.
- Split estatell's `FolioStatement` into `FolioStatementLines` (reads), `FolioStatementRows` (row construction, tags, collected-tax parent rows, server-driven actions), `FolioStatementTotals` (posted/scheduled/projected totals and discount eligibility), and `FolioStatement` (orchestrator). Showing a statement or scheduled entry never creates a folio.
- Built one shared read-only scheduled-charge calculation (`ScheduledFolioRows` + `ScheduledRowBuilder` + `ScheduledProjection` + `ReservationFolioProjection`) reused across the folio statement, reservation summary props (`ReservationOverview`), and booking-summary PDF (`BookingSummaryBuilder`).
- Reused `NightChargeQuote`, `DayUseChargeQuote`, `TaxCalculator`, batch `FolioRouter::resolverFor()`, and batch `CollectedTaxPayer::resolverFor()` for nights, day use, add-ons, discounts, tax waivers, and split guest-paid taxes. Surfaces `projection_incomplete` and `projection_problems` when required pricing or tax data is missing or refused.
- Preserved separately labelled posted balance (D-024), projected total, projected balance (preserving negative balances as credit), separate Room total, and company guest-copy price suppression across PDF and email.
- Added charge notes support (`NewChargeData::$notes`, `PostFolioCharge`), `DiscountQuote`, `ApplyDiscount` (fingerprint guard, `posting_group` UUID, proportional percent-tax reduction, open business date lock), `RemoveDiscount`, `LineTaxes`, `FolioRefusals`, `FolioPaymentRows`, `ReservationFolioController`, and `routes/staff/folio.php`.

## Ported from estatell

| estatell file                                                                          | Roommah file                                                                                           | Change                                                                                                                                                                          |
| -------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Services/Folio/FolioStatement.php` (829 lines)                                        | `Services/Reservations/FolioStatement{Lines,Rows,Totals,}.php`                                         | Split by responsibility under 300 lines; placed in `Reservations` (L6) to keep `Folio` (L5) acyclic; omitted POS, e-invoice, city-ledger, and old-system branches.              |
| `Services/Folio/ScheduledFolioRows.php`                                                | `Services/Reservations/ScheduledFolioRows.php` + `ScheduledRowBuilder.php` + `ScheduledProjection.php` | Batch-loaded waivers/routing/taxes; property-scoped idempotency + source deduplication; surfaces `incomplete` and `problems` instead of silently dropping refused quotes/taxes. |
| `Services/Folio/DayUseChargeQuote.php`                                                 | `Services/Folio/DayUseChargeQuote.php`                                                                 | Omitted Phase 23 `InclusionAllocator`; reused unit tax waivers and bed tax rate rules.                                                                                          |
| `Services/Folio/DiscountQuote.php`, `Actions/Folio/{ApplyDiscount,RemoveDiscount}.php` | Same paths                                                                                             | Scoped used-discount key check by `property_id`; locked open business date before folios; assigned shared `posting_group` UUID; enforced `StaffProperties` access.              |
| `Services/Folio/FolioPaymentRows.php`, `CollectedTaxRows.php`, `LineSourceUnits.php`   | `Services/Reservations/{FolioPaymentRows,CollectedTaxRows,LineSourceUnits}.php`                        | Property-scoped queries; omitted AR invoice and old-system branches until their phases.                                                                                         |
| `Services/Folio/LineTaxes.php`, `FolioRefusals.php`                                    | `Services/Folio/{LineTaxes,FolioRefusals}.php`                                                         | Removed POS guard; added actionable refusal messages.                                                                                                                           |

## Left out

- Payment recording/refunds/voids (Slice 2), tax changes/waivers (Slice 3), routing writes/moves/splits (Slice 4), manual folio batches/edit-line/opening balance (Slice 5), close/reopen/invoice/voucher PDFs/print settings (Slice 6).
- POS, Bukku, QNE, Loyverse, Wastays/old-system folios (cut list), city ledger (Phase 19), e-invoicing (Phase 21), packages/facilities (Phase 23).

## Fixed while porting

| ID or new | Problem                                                                                                             | Fix                                                                                                               | Test                                                      |
| --------- | ------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------- |
| New       | estatell `ScheduledFolioRows` silently returned empty or dropped taxes when pricing/tax data was missing or refused | Added `ScheduledProjection::$incomplete` and `$problems` surfaced across statement, overview, and booking summary | `tests/Feature/Folio/FolioStatementAndOperationsTest.php` |
| New       | `DiscountQuote` checked used `discount:{id}:{line}` keys without `property_id` filter                               | Scoped `used` subquery by `used.property_id = folio_lines.property_id`                                            | `tests/Feature/Folio/FolioStatementAndOperationsTest.php` |
| New       | `ApplyDiscount` and `RemoveDiscount` did not lock the open `business_dates` row                                     | Used `OpenBusinessDate::lockForProperty()` before locking affected folios in ascending ID order                   | `tests/Feature/Folio/FolioStatementAndOperationsTest.php` |

## Behavior changes

- `ReservationOverview` and `BookingSummaryBuilder` now return `scheduled_total`, `projected_total`, `projected_balance`, `projection_incomplete`, and `projection_problems` alongside separately labelled `balance` (posted balance) and `room_total`.

## Frontend contract

| Method and URL                                            | Route name           | Page component       | Props (Data class) | Permission          |
| --------------------------------------------------------- | -------------------- | -------------------- | ------------------ | ------------------- |
| `GET /p/{property:code}/reservations/{reservation}/folio` | `reservations.folio` | `reservations/folio` | `FolioTabData`     | `reservations.view` |

| Form route                                                                                                                            | Fields and rules                                                                                                                                          | On success                          | On refusal                                            |
| ------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------- | ----------------------------------------------------- |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/charges` (`reservations.folios.charges.store`)                     | `charge_item_id`, `reservation_unit_id`, `target_folio_id?`, `quantity` (1..999), `amount`, `description?`, `notes?`, `service_date?`, `idempotency_key?` | Redirect back with status           | Validation errors on matching field                   |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/charges` (`reservations.units.charges.store`)                        | Same as above (creates unit folio on first charge)                                                                                                        | Redirect back with status           | Validation errors on matching field                   |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/lines/{line}/reversal` (`reservations.folios.lines.reverse`)       | None                                                                                                                                                      | Redirect back with status           | Validation error on `folio`                           |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/discounts/quote` (`reservations.folios.discounts.quote`)           | `discount_id`, `amount?` (requires `folio.discount-open` for Open or overridden Fixed)                                                                    | JSON `{ quote: DiscountQuoteData }` | 403 / 422 JSON                                        |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/discounts` (`reservations.folios.discounts.store`)                 | `discount_id`, `amount?`, `fingerprint` (64-char SHA-256)                                                                                                 | Redirect back with status           | Validation errors (e.g. `fingerprint` on stale quote) |
| `DELETE /p/{property:code}/reservations/{reservation}/folios/{folio}/lines/{line}/discount` (`reservations.folios.discounts.destroy`) | None                                                                                                                                                      | Redirect back with status           | Validation error on `folio`                           |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    848 passed (6259 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice. Payments and refunds follow next.
