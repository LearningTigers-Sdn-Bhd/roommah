# Phase 18: Door locks and self check-in

Guests arrive with no front desk.

## Read

- estatell `docs/27-door-locks/01`, `docs/30-concierge/01`, `docs/28-api-access/03` and `05` (rules only)

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/DoorLocks`, `Services/DoorLocks` (TTLock only, without Keyport cards)
- `Actions/Concierge`, `Services/Concierge`
- Parts of `Actions/Kiosk`, `Services/Kiosk` that Concierge imports: `KioskStays`, `KioskPin`, `KioskWalkIn*`, pre-check-in tokens. Rename to `SelfCheckIn`

## Tables

`door_locks`, `door_lock_connections`, `door_passcodes`, `booking_pre_check_in_tokens`, `property_wifi_networks`, `kiosk_walk_in_holds`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice           | Build                                                                                    |
| --- | --------------- | ---------------------------------------------------------------------------------------- |
| 1   | TTLock          | Connect, map locks, PIN at check-in, change on move, remove at check-out, retry, expire. |
| 2   | Stay link       | Hashed token, lookup by code plus a second fact, lockout.                                |
| 3   | Pre-check-in    | Details, ID upload, sign, check in, show PIN.                                            |
| 4   | During the stay | Requests, info, Wi-Fi, bill, pay online, check out, refund request.                      |
| 5   | Walk-in         | Hold, pay and book from the public page.                                                 |

## Watch out

- A door PIN opens a real door. Show it only to a checked-in guest, with payment and ID rules met.
- Check-in must not fail because TTLock is down. Queue, alert staff, let the guest retry.
- A failed PIN removal must raise an alert.
- TTLock asks for an MD5 of the password. Use it once and never store or log it.
- Call it `walk_in_holds`, not `kiosk_walk_in_holds`.

## Must be tested

- No PIN before check-in, after check-out, or with an unpaid balance where the property requires payment
- Guessing a booking code is locked out
- The link of one stay cannot read another

## Done when

A guest can book, pre-check-in, get a PIN and leave alone. SEC-05 is closed.
