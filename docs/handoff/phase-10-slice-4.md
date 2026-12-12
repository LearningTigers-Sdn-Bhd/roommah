# Phase 10 slice 4: Routing, moves, and splits

Starting SHA: `cc6c360` (Phase baseline: `80d6ca40d34a2df94dd52fe73a6a13a17377a7ed`)

## Built

- Built `CreateRoutingRule` and `RemoveRoutingRule` (`Actions/Reservations`): enforces target folio ownership and Open status, selector exclusivity (`category` vs `transaction_code_id`), duplicate-rule refusal, and refuses deleting `BillingMode` rules. Future routing rules never mutate posted lines.
- Built `TransferLines` (`Actions/Folio`): moves posted charge trees (up to 200 lines; 201 refused with `too_many_lines`) by atomic reversal + copy under locked open business date and all involved folios in ascending ID order, preserving source, `service_date`, `notes`, discounts, and tax relationships (including split collected taxes). Refuses payment-owned lines and credit-move lines.
- Built `MoveCharges` (`Actions/Reservations`) and split `MoveChargesPreview` into `MoveChargesCandidates`, `MoveChargesTotals`, and `MoveChargesPreview` (all well under 300 lines). Preview and execution agree on exact before/after folio balances; any invalid selection rolls back the entire transaction.
- Built `SplitLine` (`Actions/Folio`): splits a live charge into 2–20 parts across Open folios of the same reservation with recalculated taxes (flat tax on first part for full quantity, percent taxes per part) under one `posting_group` and `transfer_group_id`.
- Built `MoveFolioCredit` and `UndoCreditMove` (`Actions/Folio`), closing the Phase 10 portion of **SEC-14**: replaced unscoped `idempotency_key LIKE` prefix lookup with property-scoped exact candidate keys + `posting_group` ownership verification so another property's matching key can never be replayed.
- Added `ReservationRoutingController`, Form Requests, and routes in `routes/staff/folio.php`.

## Ported from estatell

| estatell file                                                                | Roommah file                                                                             | Change                                                                                                                                                                                                                                       |
| ---------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Services/Folio/MoveChargesPreview.php` (687 lines)                          | `Services/Reservations/{MoveChargesCandidates,MoveChargesTotals,MoveChargesPreview}.php` | Split by responsibility under 300 lines in `Reservations` (L6).                                                                                                                                                                              |
| `Actions/Folio/{CreateRoutingRule,RemoveRoutingRule,MoveCharges}.php`        | `Actions/Reservations/{CreateRoutingRule,RemoveRoutingRule,MoveCharges}.php`             | Placed in `Reservations` (L6) for module direction; atomic rollback via `DB::transaction()` + `ActionRefused`.                                                                                                                               |
| `Actions/Folio/{TransferLines,SplitLine,MoveFolioCredit,UndoCreditMove}.php` | Same paths                                                                               | Removed POS guard; locked open business date before folios in ascending ID order; closed SEC-14 in `MoveFolioCredit` with property-scoped exact keys + `posting_group` ownership check; replaced `(float)` in `SplitLine` with `BigDecimal`. |

## Left out

- `CheckOutGroup` (Phase 11 FrontDesk): Phase 11 MUST apply the same SEC-14 rule (property-scoped keys + `posting_group` + ownership verification, never unscoped `LIKE` prefix lookups) when porting `CheckOutGroup`.

## Fixed while porting

| ID or new | Problem                                                                                                     | Fix                                                                                                                                            | Test                                                |
| --------- | ----------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| SEC-14    | estatell `MoveFolioCredit` queried `folio_lines` with unscoped `idempotency_key LIKE 'credit-move:{key}:%'` | Replaced with `property_id`-scoped exact candidate keys + `posting_group` lookup verifying all group lines belong to the requested folio scope | `tests/Feature/Folio/RoutingMovesAndSplitsTest.php` |
| New       | `SplitLine` used `(float) $part->amount <= 0` and did not lock open business date                           | Used `BigDecimal::of($part->amount)->isPositive()` and locked open business date before folios                                                 | `tests/Feature/Folio/RoutingMovesAndSplitsTest.php` |

## Behavior changes

- None for routing specificity, move, split, or credit-move math.

## Frontend contract

| Form route                                                                                                                                                         | Fields and rules                                                               | On success                                                                               | On refusal                          |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------- | ----------------------------------- |
| `POST /p/{property:code}/reservations/{reservation}/routing-rules` (`reservations.routing-rules.store`, `folio.transfer`)                                          | `target_folio_id`, `reservation_unit_id?`, `category?`, `transaction_code_id?` | Redirect back with status                                                                | Validation error on `routing_rule`  |
| `DELETE /p/{property:code}/reservations/{reservation}/routing-rules/{rule}` (`reservations.routing-rules.destroy`, `folio.transfer`)                               | None                                                                           | Redirect back with status                                                                | Validation error on `routing_rule`  |
| `POST /p/{property:code}/reservations/{reservation}/folio/move/preview` (`reservations.folio.move.preview`, `folio.transfer`)                                      | `target_folio_id`, `line_ids[]?`                                               | JSON `{ preview: { target_folio_id, max_lines, candidates, selected_count, balances } }` | 422 validation errors               |
| `POST /p/{property:code}/reservations/{reservation}/folio/move` (`reservations.folio.move.store`, `folio.transfer`)                                                | `target_folio_id`, `line_ids[]?` (max 200), `future_rules[]?`                  | Redirect back with status                                                                | Validation errors on matching field |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/lines/{line}/split` (`reservations.folios.lines.split`, `folio.manual`)                         | `parts[]` (`folio_id`, `amount`, 2..20), `reason`                              | Redirect back with status                                                                | Validation errors on matching field |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/credit-moves` (`reservations.folios.credit-moves.store`, `payment.record`)                      | `moves[]` (`folio_id`, `amount`), `note?`, `idempotency_key`                   | Redirect back with status                                                                | Validation errors on matching field |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/lines/{line}/undo-credit-move` (`reservations.folios.lines.undo-credit-move`, `payment.record`) | None                                                                           | Redirect back with status                                                                | Validation error on `folio`         |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    858 passed (6374 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- Phase 11 (`CheckOutGroup`) must enforce property-scoped keys and `posting_group` ownership verification to finish the FrontDesk half of SEC-14.
