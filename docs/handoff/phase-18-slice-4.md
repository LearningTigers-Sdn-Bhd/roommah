# Phase 18 slice 4: Stay settlement and services

## Built

Guest session routes expose property information, active Wi-Fi, unit charges and receipts. Staff save Wi-Fi by property and SSID; passwords are encrypted. Refund requests create staff work, not ledger entries. Checkout refuses pending refunds and held deposits, uses FrontDesk settlement, closes eligible unit folios, and revokes the stay grant.

## Ported from estatell

| Source                                                                          | Roommah                                                                                                                   |
| ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| `Actions/Concierge/{StartStayPayment,ConfirmStayPayment,RecordStayPayment}.php` | `Actions/SelfCheckIn/{StartGuestStayPayment,ConfirmGuestStayPayment}.php`, `Actions/Payments/RecordCapturedStayOrder.php` |
| Concierge bill, information, request and checkout actions                       | `GuestStayBill`, `GuestPropertyServices`, `SubmitGuestStayRequest`, `CheckOutGuestStay`                                   |

## Left out

Company and master folios, e-invoicing, and automatic guest-requested refunds. Refund assistance is available while checked in; after checkout guests must contact staff because the guest session is revoked.

## Fixed while porting

Browser signatures alone do not authorize ledger postings. Browser confirmation checks an authenticated provider capture; signed webhook evidence uses the same posting action and immutable idempotency key. Wrong amounts do not post. Existing booking-hold orders retain their target and confirmation path.

## Behavior changes

Stay orders inherit the property's booking-site payment mode and retain it with their amount, currency and purpose. Checkout with a held deposit or pending refund requires staff. Schema adds a scoped stay target to `gateway_payments`, exactly one target per order, and `property_wifi_networks`. Down migration refuses to remove persisted stay payment history.

Payment retries check open orders with Curlec before quoting a balance. A recovered capture follows the same verification and posting path as a webhook. A 409 with `nothing_due` means refresh the bill. On `payment_pending`, wait for reconciliation and contact staff if it persists. Do not initiate another payment.

## Frontend contract

JSON under `/self-check-in/{property}/stay`; no new page components. All guest endpoints require the verified grant. Routes use the `self-check-in.` name prefix.

| Route                    | Input and response                                                                               |
| ------------------------ | ------------------------------------------------------------------------------------------------ |
| `GET bill`               | `currency`, `balance`, `lines`, `assistanceRequired`; no internal descriptions                   |
| `GET receipts/{receipt}` | Scoped completed payment receipt number, amount, currency and received date; foreign records 404 |
| `GET information`        | Property contact and hours, active Wi-Fi; checked-in guests only                                 |
| `POST requests`          | Valid request `type` and `details` up to 500 characters; 201 or 409                              |
| `POST refund-request`    | `details` up to 500 characters; 201 or 409; no financial write                                   |
| `POST payment`           | Server-priced order, key, minor amount, currency and mode                                        |
| `POST payment/confirm`   | `order_id`, `payment_id`, hex `signature`; 200 paid, 202 pending, 422 invalid signature          |
| `POST checkout`          | No fields; 200 and access revoked, 409 assistance, 404 without a grant                           |

`PUT /p/{property}/settings/self-check-in/wifi` requires `settings.manage`; `ssid`, nullable `password`, boolean `active`; 204 on success.

## Results

Focused payment, booking and folio regressions plus architecture: 38 tests, 208 assertions. Guest services: 1 test, 14 assertions. PHPStan and Pint passed. Live Curlec acceptance not run.

## Open

Shared files: Curlec gateway contract and HTTP adapter, `GatewayPayment`, `ProcessCurlecEvent`, `CloseFolio`, and `routes/self-check-in.php`. Upgrade, rollback and reapplication passed on a seeded database before any live payments.
