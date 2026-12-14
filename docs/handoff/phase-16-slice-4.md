# Phase 16 slice 4: Hold, pay and confirm

## Built

Twenty-minute holds with encrypted guest data, availability binding, confirmation, expiry, late-payment refund and 30-day purge.

## Ported from estatell

Source pinned to `352deaf75`.

| estatell file                                      | Roommah file                                       | Change                                                                     |
| -------------------------------------------------- | -------------------------------------------------- | -------------------------------------------------------------------------- |
| `app/Actions/BookingEngine/CreateBookingHold.php`  | `app/Actions/BookingEngine/CreateBookingHold.php`  | Reprice and recheck availability under room-type locks.                    |
| `app/Actions/BookingEngine/ConfirmBookingHold.php` | `app/Actions/BookingEngine/ConfirmBookingHold.php` | Convert without counting the hold twice; write the immutable advance once. |

## Left out

Channels listener and outbox, owned by the sibling branch.

## Fixed while porting

BookingHoldTest checks the exact expiry, encrypted persistence and purge, synchronous inventory events, and both return/webhook arrival orders. LatePaymentConcurrencyTest verifies two PostgreSQL processes contend for one room and resolve to one reservation, one payment and one refund.

## Behavior changes

A hold stops consuming inventory at the expiry instant, even if scheduled cleanup has not run.

## Frontend contract

POST `/api/booking/v1/properties/{code}/holds` takes dates, quoted `total`, guest and 1–50 lines. GET/DELETE `/api/booking/v1/holds/{token}` reads/releases; POST `…/payment` starts checkout, with approved `return_url` for API-only. Poll until `booking_token` is available. New holds use the six-month arrival window.

## Results

The recovered payments, auth, reads, checkout, cancellation and schema depended on each other, so the runnable backend lands together. Handoffs remain separate. Verification: focused booking and architecture suite passed 56 tests / 508 assertions on isolated PostgreSQL; additional final results are recorded in the delivery summary.

## Open

Auditor: verify hold creation, release/expiry, confirmation and cancellation reach the Channels outbox, including correct inclusive nights and no duplicate inventory change after replay. Shared event: `app/Events/Availability/InventoryChanged.php`.
