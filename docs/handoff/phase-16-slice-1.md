# Phase 16 slice 1: Curlec payments

## Built

Separate test and live orders, signed webhook receipts, verified browser redirects, refund attempts and parts, and finance alerts.

## Ported from estatell

Source pinned to `352deaf75`.

| estatell file                                 | Roommah file                                       | Change                                              |
| --------------------------------------------- | -------------------------------------------------- | --------------------------------------------------- |
| `app/Services/Payments/CurlecGateway.php`     | `app/Integrations/Curlec/HttpCurlecGateway.php`    | HTTP timeouts; credentials never fall across modes. |
| `app/Actions/Payments/ProcessCurlecEvent.php` | `app/Actions/BookingEngine/ProcessCurlecEvent.php` | Retain and alert on unmatched paid events.          |

## Left out

POS and unrelated gateways.

## Fixed while porting

SEC-07: capture, order, account, currency and exact minor units checked before posting. CurlecPaymentTest covers five deliveries, unknown order, signed mismatches, stale failure, closed dates and gateway failures. A browser return never posts money.

## Behavior changes

Signed browser return reports verification only. Orders remain separate from posted ledger payments.

## Frontend contract

POST `/webhooks/curlec` or `/webhooks/curlec/test` sends signed JSON, answers 200 on accepted delivery. GET/POST `/webhooks/curlec/return/{token}` checks signature and redirects 303 with `payment=confirming` or `payment=failed`. Checkout results contain public key, order, currency, minor-unit amount, callback, timeout and test flag.

## Results

The recovered payments, auth, reads, checkout, cancellation and schema depended on each other, so the runnable backend lands together. Handoffs remain separate. Verification: focused booking and architecture suite passed 56 tests / 508 assertions on isolated PostgreSQL; additional final results are recorded in the delivery summary.

## Open

No authorized Curlec sandbox credentials available. In an authorized sandbox, configure only test keys and test webhook secret; create a test site, pay through checkout, wait for the signed order webhook, cancel and wait for the signed refund webhook. Recheck reconciliation and notification delivery. Automated fake-provider checks are not sandbox verification.
