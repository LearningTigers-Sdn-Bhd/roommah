# Phase 10 slice 3: Tax changes

Starting SHA: `1f5dd4f` (Phase baseline: `80d6ca40d34a2df94dd52fe73a6a13a17377a7ed`)

## Built

- Built `WaiveUnitTax`, `RemoveUnitTaxWaiver`, and `TaxWaiverResult`: waives eligible taxes on a reservation unit for future scheduled nights and atomically reverses live posted tax lines (including collected taxes split onto unit folios) under locked unit -> open business date -> affected folios in ascending ID order.
- Built `PostLineTax`, `AddLineTax`, `RemoveLineTax`, and `RecalculateLineTax`: appends exclusive tax additions, reverses removed tax lines, and recalculates posted charge taxes by reversal + replacement while preserving the charge's original `service_date`, `posting_group` UUID, and immutable audit trail.
- Added `ReservationTaxController`, Form Requests (`WaiveUnitTaxRequest`, `AddLineTaxRequest`, `RemoveLineTaxRequest`, `RecalculateLineTaxRequest`), and routes in `routes/staff/folio.php`.

## Ported from estatell

| estatell file                                                                 | Roommah file                                                  | Change                                                                                                                                                                                                                                                                      |
| ----------------------------------------------------------------------------- | ------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Actions/Folio/{WaiveUnitTax,RemoveUnitTaxWaiver}.php`                        | `Actions/Reservations/{WaiveUnitTax,RemoveUnitTaxWaiver}.php` | Moved to `Reservations` (L6) to keep `Folio` (L5) acyclic; locked unit -> open business date -> affected folios in ascending ID order; property-scoped all line queries; assigned shared `posting_group` UUID.                                                              |
| `Actions/Folio/{PostLineTax,AddLineTax,RemoveLineTax,RecalculateLineTax}.php` | Same paths                                                    | Locked open business date -> all affected folios (including split collected-tax folios) in ascending ID order; resolved unit nationality via `StayLedgerRepository::nationalityForLineSource()`; scoped all queries by `property_id`; assigned shared `posting_group` UUID. |

## Left out

- `manual_batch_id` linkage on tax line operations (wired in Slice 5 when `folio_manual_batches` is added).

## Fixed while porting

| ID or new | Problem                                                                                                                        | Fix                                                                                                                     | Test                                     |
| --------- | ------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------- | ---------------------------------------- |
| New       | estatell `RemoveLineTax` and `RecalculateLineTax` only locked the charge's folio, leaving a split collected-tax folio unlocked | Collect and lock all affected folios (charge + tax children) in ascending ID order after locking the open business date | `tests/Feature/Folio/TaxChangesTest.php` |
| New       | estatell `AddLineTax` and `RecalculateLineTax` counted prior keys without `property_id` filter                                 | Scoped all `folio_lines` lookups by `property_id`                                                                       | `tests/Feature/Folio/TaxChangesTest.php` |

## Behavior changes

- None for tax waiver or line-tax calculation math.

## Frontend contract

| Form route                                                                                                                                                         | Fields and rules                                                                                    | On success                | On refusal                          |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------- | ------------------------- | ----------------------------------- |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/tax-waivers` (`reservations.units.tax-waivers.store`, `folio.waive-tax`)                          | `tax_ids[]`, `reason` (`TaxWaiverReason`), `paid_to?` (required when `paid_elsewhere`), `reference` | Redirect back with status | Validation error on `tax_ids`       |
| `DELETE /p/{property:code}/reservations/{reservation}/units/{unit}/tax-waivers/{tax}` (`reservations.units.tax-waivers.destroy`, `folio.waive-tax`)                | None                                                                                                | Redirect back with status | Validation error on `tax_id`        |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/lines/{line}/taxes` (`reservations.folios.lines.taxes.store`, `folio.manual`)                   | `tax_ids[]`, `reason`                                                                               | Redirect back with status | Validation errors on matching field |
| `DELETE /p/{property:code}/reservations/{reservation}/folios/{folio}/lines/{line}/taxes` (`reservations.folios.lines.taxes.destroy`, `folio.manual`)               | `tax_line_ids[]`, `reason`                                                                          | Redirect back with status | Validation errors on matching field |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/lines/{line}/taxes/recalculate` (`reservations.folios.lines.taxes.recalculate`, `folio.manual`) | `reason`                                                                                            | Redirect back with status | Validation errors on matching field |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    854 passed (6329 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice. Routing, moves, and splits follow next.
