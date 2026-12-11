# Phase 25: Kiosk and card hardware

Self-service kiosk, door card writer and MyKad reader. **Start only when the owner asks.**

## Read

- estatell `docs/28-api-access/02`, `03`, `05`, `docs/27-door-locks/02`, `docs/11-guests/05`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Kiosk`, `Services/Kiosk` (what phase 18 did not take)
- Kiosk parts of `Actions/ApiAccess`, `Services/ApiAccess`
- `Services/Keyport`, and the Keyport Actions in `Actions/DoorLocks`

## Tables

`kiosks`, `keyport_devices`, `keyport_jobs`, `keyport_pairing_codes`, `door_cards`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice             | Build                                                   |
| --- | ----------------- | ------------------------------------------------------- |
| 1   | Kiosk             | Pairing and check-in API, as a client of `SelfCheckIn`. |
| 2   | Keyport and MyKad | Card writing and ID reader, server side only.           |

## Watch out

- A kiosk stands in public. Its token reaches one property and only check-in routes.
- A door card opens a real door. Apply the same rules as the PIN in phase 18.

## Must be tested

- A pairing code cannot be used twice or after expiry
- A kiosk token cannot read another property or a staff route
- Keyport device routes are rate limited

## Done when

A guest can check in at a kiosk and get a card. SEC-18 is closed.
