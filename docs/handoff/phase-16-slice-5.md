# Phase 16 slice 5: Manage booking

## Built

Guest lookup, view, cancellation preview, saved cancellation terms and verified refund posting.

## Ported from estatell

Source pinned to `352deaf75`.

| estatell file                                         | Roommah file                                                   | Change                                                                              |
| ----------------------------------------------------- | -------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| `app/Http/Controllers/Api/Booking`                    | `app/Http/Controllers/Api/Booking/ManageBookingController.php` | Require the booking owner or both recovery facts; never disclose which fact failed. |
| `app/Actions/BookingEngine/SaveCancellationTerms.php` | `app/Actions/BookingEngine/SaveCancellationTerms.php`          | Apply saved terms through current reservation and ledger services.                  |

## Left out

Commission and frontend.

## Fixed while porting

ManageBookingTest verifies lookup lockout and the fake-provider full/partial/zero refund journey, including changed live policy and duplicate cancellation/delivery. Cancellation checks expected amount again and rolls back on refusal.

## Behavior changes

A refund remains pending until verified externally. Cancellation uses the saved terms.

## Frontend contract

POST `/api/booking/v1/properties/{code}/bookings/find` takes `short_code` and email. GET `/api/booking/v1/bookings/{token}` returns booking, rooms, saved terms and refund lifecycle. GET/POST `…/cancellation` previews/submits. POST takes `expected_refund` and a key; stale refund answers 409.

## Results

The recovered payments, auth, reads, checkout, cancellation and schema depended on each other, so the runnable backend lands together. Handoffs remain separate. Verification: focused booking and architecture suite passed 56 tests / 508 assertions on isolated PostgreSQL; additional final results are recorded in the delivery summary.

## Open

Provider settlement and staff follow-up for permanent provider refusals need sandbox and operational review.
