# Handoff: Phase 11, Slice 4 — Group Check-out and SEC-14

- **Starting SHA:** `7b7c08988863b6436aaf74e5cdcd75bb07d969be` (Slice 3 HEAD: `2e18513`)
- **Branch:** `main`
- **Commit:** pending

## What was built

Atomic multi-unit group check-out, pooled one-payment-for-all settlement, combined multi-page receipt PDFs, and the remaining **SEC-14** property/ownership-scoped replay hardening for `CheckOutGroup`.

### Relevant estatell source files

- `docs/18-front-desk/05-group-check-out.md`
- `app/Actions/FrontDesk/CheckOutGroup.php`, `GroupCheckOutRow.php`, `OnePayment.php`
- `app/Services/FrontDesk/GroupCheckOutPreview.php`
- `app/Http/Controllers/Reservations/ReservationGroupCheckOutController.php`

### Roommah implementation paths

- **DTOs (`app/Data/FrontDesk/`):** `GroupCheckOutCollectData`, `GroupCheckOutRow`, `OnePaymentData`, `GroupCheckOutRowData`, `GroupCheckOutMasterData`, `GroupCheckOutOpenFolioData`, `GroupCheckOutSummaryData`, `GroupCheckOutPreviewData`, `GroupCheckOutResult`.
- **Services (`app/Services/FrontDesk/`):**
    - `GroupCheckOutClassifier` (unit classification `ready`/`departs_later`/`charged_elsewhere`/`out`/`not_arrived`/`cancelled`, `isOffered()`, `movableTotal()`).
    - `GroupCheckOutSummaryBuilder` (preview summary totals, open Master/ThirdParty folios, active payment methods).
    - `GroupCheckOutPreview` (pure read-only preview including pending nights, held payments, permission-filtered guest names, and folio lock awareness).
    - `GroupCheckOutReplay` (**SEC-14** scoped replay and ownership verifier).
    - `GroupCheckOutRefusals` (maps refusals to field-scoped `units.{id}` or `group` errors).
    - `GroupReceiptPdfBuilder` (deterministic multi-page receipt PDF via `PaymentReceiptBuilder` and `SafePdfFactory`).
- **Actions (`app/Actions/FrontDesk/`):**
    - `GroupCheckOutRefused` (internal rollback exception).
    - `GroupCheckOutRowSettler` (individual collect, individual refund, or move charges to Master with held-payment refunds).
    - `GroupCheckOutOnePayment` (validates payer membership, exact pooled amount under lock, moves non-payer charges to payer folio via `TransferLines`, refunds held payments on non-payer units if any, records exactly one payment via `RecordPayment`).
    - `CheckOutGroup` (locks reservation, units, and folios in deterministic ID order; posts pending nights once; executes one-payment or per-row settlement; checks out `CheckedIn` units via `CheckOutUnit`; settles and closes open zero-balance Unit folios on already-departed units with late charges without checking them out twice).
- **HTTP & Views:**
    - `App\Http\Controllers\FrontDesk\GroupCheckOutController` (`show`, `preview`, `store`, `receipts`)
    - `App\Http\Requests\FrontDesk\CheckOutGroupRequest`, `CheckOutGroupPreviewRequest`, `CheckOutGroupReceiptsRequest`
    - `resources/views/pdf/group-receipts.blade.php`
    - `routes/staff/front-desk.php`

## Security findings fixed (SEC-14 — `CheckOutGroup` portion)

- **Removed unscoped `FolioLine` idempotency lookups and `LIKE` prefix matching:**
    - `App\Services\FrontDesk\GroupCheckOutReplay` generates property-, reservation-, and unit-scoped idempotency keys (`gco:p{property}:r{reservation}:u{unit}:pay:{key}`, `:one:{key}`, `:ref:{key}`, `:mref:{key}:{paymentId}`).
    - `verifyPaymentKey()` and `verifyRefundKey()` strictly scope every `FolioLine`, `Folio`, and `Payment` query to `property_id`, verify `folio.reservation_id`, verify `folio.id`, verify that every line in `posting_group` belongs to `(property_id, folio_id)`, verify non-refund/refund `Payment` row linkage, and verify exact `BigDecimal` amount equality.
    - Any key collision on the same property belonging to a different reservation, folio, `posting_group`, or amount is refused with `GroupCheckOutResult::REFUSAL_IDEMPOTENCY_CONFLICT`.
    - Same raw idempotency key submitted in a second property is completely isolated and executes cleanly without leaking or replaying the first property's ledger.
- Audit correction — Retry checks match the original payment method and principal, excluding the recorded card fee and tax. A direct refund cannot stand in for a group refund. Each refund key must identify its original payment on the same folio.
- **Regression evidence:** `tests/Feature/FrontDesk/GroupCheckOutTest.php` (`SEC-14 enforces property, reservation, folio, posting_group, and amount isolation on idempotency keys` and the two-process PostgreSQL concurrency test).
- Final security closure confirmation is left to the independent auditor.

## Source behavior preserved & intentional changes

- Preserved unit classification (`ready`, `departs_later`, `charged_elsewhere`, `out`, `not_arrived`, `cancelled`), pending-night quoting/posting, individual collect/refund, move-to-Master with held-payment refund, pooled one-payment-for-all, late-charge settlement on already-departed units, and deterministic multi-page receipt PDFs rejecting foreign/refund payments.
- Decomposed estatell's oversized `GroupCheckOutPreview` (478 lines) and `CheckOutGroup` (487 lines) into focused classes all under 300 lines.
- City ledger Master settlement (`settle_master: true`) is explicitly refused with `city_ledger_deferred` (Phase 19 dependency); `can_settle_to_city_ledger` is `false` in preview.

## Migrations, permissions, and routes

- **Migrations:** none.
- **Permissions:** reuses `reservations.view`, `front-desk.check-out`, `payment.record`, `payment.refund`, `folio.transfer`, `folio.reopen`, `guests.view`, `front-desk.waive-fees`.
- **Routes (`routes/staff/front-desk.php`, `auth`, `property.access`, `scopeBindings()`):**

| Method & URI                                                           | Route name                        | Permission             | Behavior                                                                             |
| ---------------------------------------------------------------------- | --------------------------------- | ---------------------- | ------------------------------------------------------------------------------------ |
| `GET /p/{property:code}/reservations/{reservation}/check-out`          | `reservations.check-out`          | `front-desk.check-out` | Inertia `reservations/check-out` with `checkOut`, `canWaiveFees`, `canPrintReceipts` |
| `POST /p/{property:code}/reservations/{reservation}/check-out/preview` | `reservations.check-out.preview`  | `front-desk.check-out` | JSON `GroupCheckOutPreviewData` (pure read-only)                                     |
| `POST /p/{property:code}/reservations/{reservation}/check-out`         | `reservations.check-out.store`    | `front-desk.check-out` | Executes `CheckOutGroup`; redirects with `status` + `group_check_out` or `errors`    |
| `GET /p/{property:code}/reservations/{reservation}/check-out/receipts` | `reservations.check-out.receipts` | `payment.record`       | Streams multi-page PDF via `SafePdfFactory`; 404 on foreign/refund IDs               |

## Events dispatched

- Reuses `StayCheckedOut` and post-commit `SendStayCheckOutEmailJob` via `CheckOutUnit` for each `CheckedIn` unit checked out.

## Tests added

- `tests/Feature/FrontDesk/GroupCheckOutTest.php` (6 tests, 73 assertions):
    - Multi-room checkout via individual collect, move to Master, and late charge settlement on an already-departed unit.
    - One-payment-for-all creating exactly one payment and idempotent double-submit replay.
    - SEC-14 cross-property isolation, cross-reservation/raw-key conflict refusal, and tampered-amount replay refusal.
    - Duplicate unit, wrong payer, stale pooled amount, missing card reference, mid-flight atomic rollback, and unauthorized action refusals.
    - HTTP preview, malformed scientific-notation input (422), cross-property 404, receipt PDF success, foreign payment 404, and missing permission 403.
    - Real 2-process PostgreSQL concurrency test verifying simultaneous one-payment submissions produce exactly 1 payment.

## Verification

- `vendor/bin/pint --dirty --format agent`: passed
- `vendor/bin/phpstan analyse --memory-limit=1G`: `[OK] No errors`
- `php artisan test --compact --parallel`: `894 passed (6,770 assertions)`
- `composer audit`: `No security vulnerability advisories found.`
- Latest GitHub Actions run before push: `49057840764` (`completed` / `success`).

## Deferred dependencies

- **City ledger / AR Master settlement (Phase 19):** `settle_master: true` returns `REFUSAL_CITY_LEDGER_DEFERRED`; `can_settle_to_city_ledger` is `false`.
- **Real e-invoice `FolioLock` (Phase 21):** uses `FolioLock` contract (`NullFolioLock` default).
