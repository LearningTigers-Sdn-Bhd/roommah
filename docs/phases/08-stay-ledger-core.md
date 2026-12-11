# Phase 08: Stay and ledger core

The tables and engines under every booking: stays, availability and the ledger. No pages yet.

## Read

- estatell `docs/10-availability/01`, `docs/12-reservations/01`, `docs/13-folio/01`, `02`, `09`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Services/Availability`
- `Actions/Folio`: opening a folio, posting, reversing
- `Services/Folio`: balance, taxes
- `Actions/NightAudit/PostRoomCharges`, `PostMissedNights`, `PostScheduledAddOns` become `Actions/Folio`
- Models and factories for all tables below

## Tables

`companies`, `booking_sources`, `market_segments`, `reservations`, `reservation_units`, `reservation_unit_children`, `unit_nights`, `unit_guests`, `unit_add_ons`, `unit_day_uses`, `reservation_unit_tax_waivers`, `folios`, `folio_lines`, `folio_routing_rules`, `payments`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice               | Build                                                                                                                                          |
| --- | ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Schema              | All tables below with constraints, models, enums with transitions, factories. `companies` is table and model only; phase 19 adds its features. |
| 2   | Availability        | Free rooms, beds and day use for dates. Blocks count. Locking rule for booking the last room.                                                  |
| 3   | Ledger engine       | Post, reverse, tax lines, balance, business-date rule, idempotency, routing to a folio.                                                        |
| 4   | Room charge posting | Post nights and add-ons. Running twice posts once.                                                                                             |

## Watch out

- This is the most important phase. Everything later trusts it. Read all constraint migrations in estatell.
- The database must refuse two stays in one room on one night, whatever the code does.
- Add `property_id` and `posting_group` (uuid) to ledger lines, and make idempotency keys unique per property.
- Availability leaves room for holds from phase 16: one place that lists what takes a room.
- Balances are calculated, never stored. Index for it.

## Must be tested

- Two connections booking the last room: one wins
- Posting twice with one key gives one line
- A closed business date refuses posting
- An update or delete on a ledger line fails
- All cases in estatell `docs/13-folio/09-folio-test-cases.md` that need no page

## Done when

A factory-made stay can be charged, taxed, reversed and balanced to the sen.
