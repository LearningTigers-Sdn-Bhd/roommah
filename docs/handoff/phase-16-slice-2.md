# Phase 16 slice 2: Booking API foundation

## Built

Sanctum bearer clients, exact abilities, expiry/revocation, tenant reach, safe request errors, throttles and idempotency.

## Ported from estatell

Source pinned to `352deaf75`.

| estatell file                                     | Roommah file                                      | Change                                                   |
| ------------------------------------------------- | ------------------------------------------------- | -------------------------------------------------------- |
| `app/Http/Middleware/AuthenticateApiToken.php`    | `app/Http/Middleware/AuthenticateApiToken.php`    | Booking client only; no staff-session fallback.          |
| `app/Http/Middleware/ReplayIdempotentRequest.php` | `app/Http/Middleware/ReplayIdempotentRequest.php` | Fingerprints validated request inputs, not only the key. |

## Left out

Kiosk, POS, demo credentials and future marketplace clients.

## Fixed while porting

SEC-06: scoped repeat returns first response; changed input returns 409. SEC-10: failed booking token authentication returns 401; framework authentication errors keep the existing 401 envelope. SEC-19: property tokens cannot override address with X-Guest-IP; lookup uses request IP. BookingApiAccessTest covers these plus token expiry, revocation, isolation and throttling.

## Behavior changes

A changed input cannot replay an old key. Forwarded IP is trusted only for microsite tokens.

## Frontend contract

`/api/booking/v1` is server-to-server. Use `Authorization: Bearer …`; hold creation, payment initiation and cancellation require `Idempotency-Key`. Replay sends `Idempotent-Replayed: true`; validation uses `error.fields`. Provision a trusted token via `booking-engine:create-microsite-client`; rotate with `--replace`.

## Results

The recovered payments, auth, reads, checkout, cancellation and schema depended on each other, so the runnable backend lands together. Handoffs remain separate. Verification: focused booking and architecture suite passed 56 tests / 508 assertions on isolated PostgreSQL; additional final results are recorded in the delivery summary.

## Open

Use a shared cache with atomic locks in deployed environments.
