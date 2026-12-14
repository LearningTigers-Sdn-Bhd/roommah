# Phase 18 slice 5: Paid walk-in booking

## Built

Same-day overnight search, price confirmation, ten-minute hold, Curlec order, status and release. `walk_in_holds` records one scoped link to `booking_holds`; only the underlying booking hold consumes inventory, publishes outbox changes and owns the gateway order. Existing expiration, confirmation and late-payment resolution operate on that hold.

## Ported from estatell

`Services/Kiosk/KioskWalkIn.php` and Concierge walk-in booking inform `WalkInAvailability`, `WalkInBookingView` and `CreateWalkInHold`. Pricing and payment use Roommah BookingEngine services rather than a second checkout stack.

## Left out

Physical kiosk endpoints and legacy unpaid reservations. Public walk-in currently offers rooms, not dorm beds or day use. Provider acceptance remains staging work.

## Fixed while porting

The same room-type row lock serializes walk-in and booking-engine inventory. Normalize local calendar dates before comparing with existing hold nights. Price is recomputed behind the inventory lock; a client total is only a confirmation.

## Behavior changes

A property admin with two-factor can toggle `admin.properties.walk-in-booking.feature`; requires the Self Check-In feature too. Same-day walk-ins require an open business date matching the property calendar date, before 23:00 local time. Checkout uses a single online order, and confirmation uses the existing signed webhook path.

The property can have at most ten open walk-in holds, subject to the tighter booking-engine limits. A walk-in reserves clean capacity while held or paid and awaiting assignment. Assigned rooms are already excluded by availability. Release and expiry free the held capacity.

## Frontend contract

JSON only; use `self-check-in/entry` for navigation. Prefix `/self-check-in/{property:code}/walk-in`, route names `self-check-in.walk-in.*`.

| Route          | Input                                                                                              | Response                                                  |
| -------------- | -------------------------------------------------------------------------------------------------- | --------------------------------------------------------- |
| `POST search`  | `nights` 1–30, `adults` 1–20, optional `child_ages` list of 0–17, `nationality` ISO country        | `offers` with room type, plan, name, total and currency   |
| `POST hold`    | Search fields, `room_type_id`, `rate_plan_id`, displayed decimal `total`, `name`, `email`, `phone` | 201 expiry; 409 stale price or unavailable room           |
| `POST payment` | Browser session hold                                                                               | Provider order ID, checkout key, currency and minor units |
| `GET status`   | Browser session hold                                                                               | Hold state and confirmed booking code                     |
| `DELETE hold`  | Browser session hold                                                                               | Whether inventory has been released                       |

## Results

Walk-in, BookingEngine Curlec and late-payment concurrency, and architecture: 33 passed, 205 assertions. Separate PostgreSQL transactions produced one hold and one refusal for the last room. Paid journey exercised registration details read, check-in, simulated TTLock outage and recovery, bill, checkout and PIN removal from application state. PHPStan and Pint passed.

## Open

Verify Curlec test keys, webhook secret and account configuration (`CURLEC_TEST_KEY_ID`, `CURLEC_TEST_KEY_SECRET`, `CURLEC_TEST_WEBHOOK_SECRET`, `CURLEC_ACCOUNT`) with the non-production queue worker and scheduler. Door worker and TTLock staging settings are in slice 1. The local journey uses fakes, not live provider acceptance.

Shared changes: `CreateBookingHold`, `StartBookingHoldPayment`, `ConfirmBookingHold`, `BookingHold`, and `routes/self-check-in.php`. Reviewed against the integration base at `906bea3`.
