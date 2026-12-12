# Phase 10 slice 5: Manual folio and opening balance

Starting SHA: `a4b0cef` (Phase baseline: `80d6ca40d34a2df94dd52fe73a6a13a17377a7ed`)

## Built

- Created clean migration `2026_12_12_100001_create_folio_manual_batches_table.php` with append-only trigger (`folio_manual_batches_immutable`), composite `(folio_id, property_id)` FK, property-scoped `(property_id, idempotency_key)` uniqueness, and `folio_lines.manual_batch_id` composite FK.
- Built `FolioManualBatch` model (registered in morph map), `ManualRowType`, `ManualRowData`, `ManualBatchResult`, and wired optional `manualBatchId` into `PostFolioCharge`, `PostCharge`, `WritePaymentLedger`, and `RefundPayment`.
- Split estatell's 464-line `ManualFolioPreview` into `ManualFolioPreviewLines` (row-level validation and tax/payment/refund calculation sharing core rules), `ManualFolioPreviewTotals` (before/after balances + SHA-256 staleness fingerprint), and `ManualFolioPreview`.
- Built `PostManualBatch`: locks open business date and all touched folios in ascending ID order, checks property-scoped replay, verifies optional `expected_fingerprint` (`stale_preview`), posts mixed charges/payments/refunds atomically preserving backdated `service_date` vs `posting_date = open business date`, and rolls back the entire batch on any later row refusal.
- Built `PostOpeningBalance` and `ChangeOpeningBalance`: signed one-amount opening balance with no tax line (`service_date = go-live`), corrected strictly through append-only reversal + replacement under one shared `posting_group` UUID.
- Added `ReservationManualFolioController`, Form Requests, and routes in `routes/staff/folio.php`.

## Ported from estatell

| estatell file                                                 | Roommah file                                                                                      | Change                                                                                                                                                                       |
| ------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Services/Folio/ManualFolioPreview.php` (464 lines)           | `Services/Reservations/{ManualFolioPreviewLines,ManualFolioPreviewTotals,ManualFolioPreview}.php` | Split by responsibility under 300 lines; added SHA-256 staleness fingerprint.                                                                                                |
| `Actions/Folio/PostManualBatch.php`                           | `Actions/Reservations/PostManualBatch.php`                                                        | Locks open business date before folios in ascending ID order; property-scoped replay check; stale-preview fingerprint guard; `DB::transaction()` + `ActionRefused` rollback. |
| `Actions/Folio/{PostOpeningBalance,ChangeOpeningBalance}.php` | `Actions/Reservations/{PostOpeningBalance,ChangeOpeningBalance}.php`                              | Removed Wastays `ReverseMigratedLines` and migration-window dependency (Phase 20); locked open business date and folio; shared `posting_group` UUID.                         |

## Left out

- Old-system copied folio import (`SaveOldFolios`, `OldFolioPage`, `ReverseMigratedLines` — cut list / deferred to Phase 20 migration window).
- Closing is a separate action with its own permission and checks. Posting a manual batch or correcting a charge keeps the folio open.

## Fixed while porting

| ID or new | Problem                                                                        | Fix                                                                                                | Test                                                       |
| --------- | ------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| New       | `folio_manual_batches.idempotency_key` was globally unique in estatell         | Scoped unique index to `(property_id, idempotency_key)` and added append-only DB trigger           | `tests/Feature/Folio/ManualFolioAndOpeningBalanceTest.php` |
| New       | `PostManualBatch` had no stale-preview check against concurrent ledger changes | Added SHA-256 fingerprint from `ManualFolioPreviewTotals` verified under lock in `PostManualBatch` | `tests/Feature/Folio/ManualFolioAndOpeningBalanceTest.php` |

## Audit changes

- Manual batches lock affected reservation units before the open business date, then lock all affected folios in ID order. The action rejects duplicate row keys, replays only for the original folio, and refuses a refund against a different folio. The preview requires an open date as well.
- Folio line notes support the 500 characters already accepted by the posting form.
- Staff can correct an existing charge through a reversal and replacement on the business date. The replacement keeps the original service date and notes. A room night still uses Change price. The correction preserves existing tax destinations for tax codes that carry over.

## Behavior changes

- An edit writes an immutable manual batch and records the reason in the activity log. The folio stays open until staff use Close.

## Frontend contract

| Form route                                                                                                                                                           | Fields and rules                                                                           | On success                                                    | On refusal                          |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------- | ----------------------------------- |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/manual/preview` (`reservations.folios.manual.preview`, `folio.manual`)                            | `rows[]` (`key`, `type`, `folio_id`, `service_date`, `amount`, item/payment/refund fields) | JSON `{ preview: { rows, folios, fingerprint, has_errors } }` | 422 validation errors               |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/manual` (`reservations.folios.manual.store`, `folio.manual`)                                      | `reason`, `idempotency_key?`, `expected_fingerprint?`, `rows[]`                            | Redirect back with status                                     | Validation error on `manual_batch`  |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/opening-balance` (`reservations.units.opening-balance.store`, `folio.manual`)                       | `amount` (signed decimal), `legacy_number?`                                                | Redirect back with status                                     | Validation errors on matching field |
| `PUT /p/{property:code}/reservations/{reservation}/folios/{folio}/lines/{line}/opening-balance` (`reservations.folios.lines.opening-balance.update`, `folio.manual`) | `amount` (signed decimal), `reason`                                                        | Redirect back with status                                     | Validation errors on matching field |

Live eligible charge rows advertise `edit` in `actions`. All three edit routes require `folio.manual` and are scoped to the property, reservation, folio and line.

| Method and path suffix            | Route name                               | Contract                                                                                                                                        |
| --------------------------------- | ---------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /lines/{line}/edit`          | `reservations.folios.lines.edit.show`    | JSON `line` with `description`, `unitAmount`, `quantity` and `taxIds`                                                                           |
| `POST /lines/{line}/edit/preview` | `reservations.folios.lines.edit.preview` | Accepts `description`, `amount`, `quantity`, `tax_ids`. Returns JSON `preview` with before and after totals and a refusal code when applicable. |
| `POST /lines/{line}/edit`         | `reservations.folios.lines.edit`         | Same fields plus `reason` and UUID `idempotency_key`. Redirects back with status or field errors.                                               |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    861 passed (6402 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice. Close, invoice, reopen, and print settings follow in Slice 6.
