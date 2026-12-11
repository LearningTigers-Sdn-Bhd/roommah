# Phase 06: Rates

What a night costs, and when it may be sold.

## Read

- estatell `docs/08-rates/01` to `04`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Rates`, `Services/Rates` (without package and company parts)

## Tables

`rate_plans`, `rate_plan_room_types`, `rates`, `rate_occupancy_prices`, `rate_hour_prices`, `rate_plan_child_prices`, `rate_plan_stay_discounts`, `rate_plan_arrival_weekdays`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                       | Build                                                                                        |
| --- | --------------------------- | -------------------------------------------------------------------------------------------- |
| 1   | Rate plans                  | Create, edit, archive, reorder, room types, cancellation terms, arrival weekdays.            |
| 2   | Prices                      | Daily rates, occupancy and child prices, restrictions, day-use hours.                        |
| 3   | Pricing strategies          | One class per pricing basis. A quote service that returns a price per night with the reason. |
| 4   | Derived plans and discounts | Percent or fixed from a parent, stay discounts, no loops.                                    |
| 5   | Rate calendar               | Grid read and bulk save for a date range.                                                    |

## Watch out

- The calendar reads thousands of cells. Load a range in a fixed number of queries and test the count.
- Rate saves use upserts. Two people saving at once must not create duplicates.
- Dispatch `RatesChanged` after commit. Channels listen in phase 15.
- Leave out package pricing (23) and company plans (19), but keep the strategy open to a new class.

## Must be tested

- Quote table: each basis, children, extra adults, derived plan, stay discount, closed to arrival, minimum stay
- A derived plan cannot point at itself through others

## Done when

A quote for any dates and guests matches estatell's tests.
