# Phase 10 slice 2: Payments and refunds

Starting SHA: `2c439c3` (Phase baseline: `80d6ca40d34a2df94dd52fe73a6a13a17377a7ed`)

## Built

- Built `PaymentQuote`, `PaymentQuoteResult`, `AvailablePaymentMethod`, `PaymentRefusals`, `NewPaymentData`, and `PaymentResult`.
- Built `RecordPayment` + `WritePaymentLedger`: validates method, purpose, reference, ownership, and open business date; enforces `deposit_on_unit_only` (SecurityDeposit on unit folio only) and `advance_on_master` (Advance routed to Master when room charges route to Master); creates the unit folio on first qualifying posting; posts surcharge, surcharge tax, payment line, receipt number (`DocumentType::Receipt`), and `payments` row atomically under one `posting_group` UUID.
- Built `RefundPayment`, `VoidPayment`, `RefundHeldPayment`, and `RefundFolioCredit`: locks open business date, folio, and original payment row before checking remaining refundable balance; enforces same-business-day unrefunded full-amount void rule; enforces `payment.refund-other-method`, mandatory reason, and cash-only-to-cash restriction; leaves surcharges unrefunded; rolls back atomically on any part refusal via `DB::transaction()` + `ActionRefused`.
- Added `ReservationPaymentController`, payment Form Requests (`QuotePaymentRequest`, `StorePaymentRequest`, `StoreRefundRequest`, `VoidPaymentRequest`, `RefundCreditRequest`), and staff payment routes in `routes/staff/folio.php`.
- Verified `payments_receipt_check` (`(refund_of_id IS NULL) = (receipt_number IS NOT NULL)`) matches staff payments (always allocated a receipt number) and refunds (always null receipt number); deferred Old system and OTA channel no-receipt exceptions to their designated phases.

## Ported from estatell

| estatell file                                                                                    | Roommah file                                              | Change                                                                                                                                                                                                                                                                                         |
| ------------------------------------------------------------------------------------------------ | --------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Actions/Payments/RecordPayment.php`                                                             | `Actions/Payments/{RecordPayment,WritePaymentLedger}.php` | Split under 300 lines; uses `BillableReservation`/`BillableUnit`/`StayLedgerRepository` contracts (keeps `Payments` L5 independent of `Reservations` L6); locks unit -> open business date -> folio; scopes idempotency by `property_id` + reservation ownership; shared `posting_group` UUID. |
| `Actions/Payments/RefundPayment.php`                                                             | `Actions/Payments/RefundPayment.php`                      | Locks open business date -> folio -> original payment row (`lockForUpdate()`); replaced `(float)` check with `BigDecimal`; scoped idempotency by `property_id` + `refund_of_id`; omitted Curlec webhook/manual override until Phase 16.                                                        |
| `Actions/Payments/{VoidPayment,RefundHeldPayment,RefundFolioCredit}.php`                         | Same paths                                                | Replaced manual `beginTransaction`/`rollBack` with `DB::transaction()` + `ActionRefused`; removed FrontDesk `CheckOutSettlement` upward dependency and unscoped `LIKE` prefix lookup; deferred online refunds to Phase 16.                                                                     |
| `Services/Payments/{PaymentQuote,PaymentQuoteResult,AvailablePaymentMethod,PaymentRefusals}.php` | Same paths                                                | Pure `BigDecimal`/`Money` arithmetic; excluded `OldSystem` until migration-window phase.                                                                                                                                                                                                       |

## Left out

- Curlec online payment/refund integration (Phase 16).
- Old system payment method & migration window (Phase 20; arrival-import deposit refusal preserved).
- Receipt PDF rendering (`PaymentReceipt` arrives in Slice 6 with print settings).

## Fixed while porting

| ID or new | Problem                                                                                                                                                         | Fix                                                                                                                                | Test                                                                                      |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| New       | estatell `RefundPayment` did not lock the original payment row or open business date and used `(float)`                                                         | Locked open business date -> folio -> original payment row; used `BigDecimal`                                                      | `tests/Feature/Payments/PaymentsAndRefundsTest.php` (two-connection PostgreSQL race test) |
| New       | estatell `RefundFolioCredit` used hand-written `beginTransaction`/`rollBack`, upward `FrontDesk\CheckOutSettlement` dependency, and `LIKE` prefix replay lookup | Used `DB::transaction()` + `ActionRefused`, computed held pool in `Payments` (L5), and matched exact property+folio candidate keys | `tests/Feature/Payments/PaymentsAndRefundsTest.php`                                       |

## Behavior changes

- None for payment, surcharge, refund, or void math.

## Frontend contract

| Form route                                                                                                                                                      | Fields and rules                                                                                    | On success                                                             | On refusal                          |
| --------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ----------------------------------- |
| `POST /p/{property:code}/reservations/{reservation}/payments/quote` (`reservations.payments.quote`, `payment.record`)                                           | `payment_method_id`, `amount`                                                                       | JSON `{ quote: { amount, surcharge, surcharge_tax, total, refusal } }` | 422 JSON `{ error, refusal }`       |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/payments` (`reservations.folios.payments.store`, `payment.record`)                           | `payment_method_id`, `purpose`, `amount`, `reference?`, `received_on?`, `notes?`, `idempotency_key` | Redirect to folio tab with status                                      | Validation errors on matching field |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/payments` (`reservations.units.payments.store`, `payment.record`)                              | Same as above (creates unit folio on first payment)                                                 | Redirect to new folio tab with status                                  | Validation errors on matching field |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/payments/{payment}/refunds` (`reservations.folios.payments.refunds.store`, `payment.refund`) | `amount`, `payment_method_id?`, `reason?`, `reference?`, `notes?`, `idempotency_key`                | Redirect back with status                                              | Validation errors on matching field |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/payments/{payment}/void` (`reservations.folios.payments.void`, `payment.refund`)             | `notes?`, `idempotency_key`                                                                         | Redirect back with status                                              | Validation error on `payment`       |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/refund-credit` (`reservations.folios.refund-credit.store`, `payment.refund`)                 | `amount`, `payment_method_id?`, `reason?`, `idempotency_key`                                        | Redirect back with status                                              | Validation errors on matching field |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    852 passed (6302 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice. Tax changes follow next.
