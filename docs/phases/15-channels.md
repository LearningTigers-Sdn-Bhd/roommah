# Phase 15: Channel manager

Sell on Booking.com, Airbnb and others through Channex.

## Read

- estatell `docs/21-channels/01` to `09`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Channels`, `Services/Channels`, channel jobs, commands and events
- `Http/Middleware/VerifyChannexSignature`
- `OtaChannelSeeder`

## Tables

`channel_alerts`, `channel_ari_changes`, `channel_booking_revisions`, `channel_connections`, `channel_ota_mappings`, `channel_properties`, `channel_rate_plan_mappings`, `channel_room_type_mappings`, `ota_channels`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                        | Build                                                                         |
| --- | ---------------------------- | ----------------------------------------------------------------------------- |
| 1   | Connection and mapping       | Feature flag, connect, map room types and rate plans, structure sync.         |
| 2   | Send prices and availability | Outbox, grouped changes, full sync, retry on limits.                          |
| 3   | Receive bookings             | Signed webhook and scheduled pull. New, changed, cancelled. Alerts for staff. |
| 4   | Admin and owner pages        | Status, alerts, certification checklist.                                      |

## Watch out

- Selling a room twice is the worst failure here. An availability change must always reach the outbox in the same transaction.
- Revisions arrive late, twice and out of order.
- A booking for a full room is accepted and flagged, never dropped. The OTA has already sold it.
- Amounts paid to the OTA are not cash received.
- estatell adds `unmapped_rate_plan_id` in a migration from 2026-12-05. Include it.
- Do not port OTA credentials (SEC-02).

## Must be tested

- Old revision after a new one changes nothing
- Bad signature or old timestamp is refused
- A network failure is retried and nothing is lost

## Done when

A Channex staging property syncs both ways. SEC-02 is closed.
