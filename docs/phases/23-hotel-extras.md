# Phase 23: Meals, transport, facilities, packages

Meals, boats and transfers, facilities and packages. All are required. Build them in slice order: packages come last because they combine the others.

## Read

- estatell `docs/07-meals`, `docs/24-transportation`, `docs/33-facilities`, `docs/09-packages`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Meals`, `Services/Meals`
- `Actions/Transportation`, `Actions/Boats`, `Actions/Transfers` and their Services, merged into one `Transportation` module
- `Actions/Facilities`, `Services/Facilities`
- `Actions/Events`, `Services/Events`
- `Actions/Packages`, `Services/Packages`

## Tables

`meal_periods`, `meal_redemptions`, `transport_routes`, `transport_vehicles`, `transport_crew`, `transport_departures`, `transport_departure_crew`, `transport_runs`, `transport_run_crew`, `unit_transport_legs`, `unit_transport_leg_add_ons`, `facilities`, `facility_boats`, `facility_bookings`, `facility_booking_children`, `facility_guides`, `facility_sessions`, `facility_slot_crews`, `events`, `rate_plan_inclusions`, `rate_plan_activities`, `rate_plan_package_legs`, `package_prices`, `package_price_child_amounts`, `package_stays`, `package_external_legs`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice             | Build                                                                             |
| --- | ----------------- | --------------------------------------------------------------------------------- |
| 1   | Meals             | Meal periods, what each stay is entitled to, daily meal counts.                   |
| 2   | Transport setup   | Routes, fares, vehicles, crew, legs on a stay and their charges.                  |
| 3   | Boats             | Departures, sailings, seats, boat board, manifests.                               |
| 4   | Transfers         | Van jobs, runs, assignment, multi-leg transfers.                                  |
| 5   | Facilities setup  | Facilities, kinds, sessions, guides, facility boats.                              |
| 6   | Facility bookings | Book, change, cancel, charge to a folio, timeline, activities, tours, crew.       |
| 7   | Events            | Create, confirm, complete, cancel, reopen, event folio.                           |
| 8   | Package setup     | Rate plan inclusions, activities, package prices, child prices, pricing strategy. |
| 9   | Package selling   | Book, change dates, day packages, linked stays at other properties, cancel.       |
| 10  | Extras reports    | Meal, boat, transfer and facility reports that phase 14 skipped.                  |

## Watch out

- Each of the four modules sits behind its own property feature flag and is invisible when off.
- Return to the core classes listed in `porting-rules.md` and connect the modules there.
- Restaurant meal check-in belongs to POS. Leave it out, and drop `meal_redemptions` if nothing else writes it.
- An event folio must not become a POS bill.
- The last boat seat and the last facility slot can be raced. Lock before counting.
- Changing or cancelling a stay must also move or cancel its legs, activities and charges, all or nothing.
- The split of a package price between room, meals and activities is real money. Keep estatell's rounding, and make the parts add up to the total.
- A linked package stay crosses properties. It is the one place a booking writes to another property: check the group and the permission on both.
- estatell has migrations from December 2026 for these tables. Include them.

## Must be tested

- With a flag off, its routes answer 404 and core behavior does not change
- Two people taking the last seat or slot: one wins
- Cancelling a package stay reverses every charge once
- The split adds up for odd amounts and children
- A linked stay without access to the other property is refused
- The estatell tests of each module, without POS

## Done when

A resort can sell a package with meals, a boat and an activity, run the day from the boards, and bill it correctly.
