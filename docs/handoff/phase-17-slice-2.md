# Phase 17 slice 2: Property costs and allocation

## Built

- Property costs: add, edit, stop repeating, archive. One-off or monthly, all units or chosen units, equal or by booked nights.
- `CostAllocator`: shares every cost of a month over the property's rooms, then over the days each owner held, with no lost sen.
- Staff page props for `/finance/property-costs`.

## Ported from estatell

| estatell file                                                                                                 | Roommah file                                                                         | Change                                                                                                 |
| ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------ |
| `Actions/OwnerStatements/CreatePropertyCost`, `UpdatePropertyCost`, `StopPropertyCost`, `ArchivePropertyCost` | `app/Actions/Owners/*`                                                               | Refusals throw `ActionRefused`. Update reports "nothing changed". Room checks live in `CheckCostRooms` |
| `Services/OwnerStatements/CostAllocator`, `MonthContext`                                                      | `app/Services/Owners/CostAllocator`, `MonthContext`, `CostShare`, `LargestRemainder` | New exact method, see below                                                                            |
| `Models/PropertyCost`, `scopeAppliesToMonth`                                                                  | `app/Models/Owners/PropertyCost`                                                     | Same rule. Dates are month boundaries, enforced by CHECK                                               |
| `PropertyCostController`, `PropertyCostRequest`                                                               | `app/Http/Controllers/Owners/PropertyCostController`, `PropertyCostRequest`          | Thin controller. List logic in `PropertyCostDirectory`                                                 |
| `PropertyCostSummary` (chart data)                                                                            | not ported                                                                           | No caller in this phase. Add when the owner asks for the cost chart                                    |

## Left out

- `PropertyCostSummary` trend and category totals: no route needs them yet.

## Fixed while porting

| ID or new | Problem                                                                              | Fix                                                                                         | Test                                                                                         |
| --------- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| New       | estatell rounds each ownership line alone, so shares can drift one sen from the cost | Exact split: largest remainder over the pool of rooms, then over days                       | `LargestRemainderTest`, `CostAllocatorTest` (RM100 over three, 30 handover days, many costs) |
| New       | A chosen room could be archived or a bed room                                        | `CheckCostRooms` refuses them, the pool also re-checks                                      | `PropertyCostTest`, `CostAllocatorTest`                                                      |
| New       | Dates could be any day                                                               | CHECK: `starts_on` is a first day, `ends_on` a last day of a month                          | `PropertyCostTest` database test                                                             |
| New       | A cost of another property could be reached by id                                    | `Property::propertyCosts()` scoped binding, composite foreign keys on `property_cost_rooms` | `PropertyCostTest`                                                                           |

## Behavior changes

- **Allocation reconciles to the sen.** estatell accepted a one sen drift. Roommah does not. The rule is below and needs the owner's confirmation (D-025).
- A one-off cost can no longer carry an end month. A monthly cost's end month is stored as the month's last day.

## Financial calculation and rounding rules

Whole sen, `brick/math` `BigInteger`. No float anywhere (a test greps the allocator sources).

1. **Pool.** All units: every active room that sells as a whole room. Chosen units: the chosen rooms that are still eligible.
2. **Weights.** Equal: 1 per room. By nights: booked nights of the room in the month (Confirmed, Checked in, Checked out), for any owner or none. A pool with no booked night falls back to equal weights.
3. **Room parts.** The cost, in sen, is split over the pool by weight with the **largest remainder method**. Rooms are ordered by room ID, so equal remainders favour the lower ID.
4. **Day parts.** A room's part is split over the days of the month: each ownership by the days it held in the month, then the operator by the days nobody held. Ownerships are ordered by start date, then ID. The operator is last.
5. Owner parts plus the operator part equal the cost, for every cost, always.

Individual and batch calculation use the same `MonthContext`, so the order owners are asked in never changes a sen.

RM100.00 over three owned rooms gives RM33.34, RM33.33, RM33.33.

**Decision needed (D-025):** no approved Roommah rule says which equal-weight room gets the extra sen. The lowest room ID is proposed. If the owner prefers another rule (for example the highest ID, or rotation by month) only `LargestRemainder`'s tie-break order changes. Work continues on this proposal.

## Schema

| Migration                                            | Content                                                                       |
| ---------------------------------------------------- | ----------------------------------------------------------------------------- |
| `2026_12_15_020000_create_property_costs_table`      | `property_costs`, CHECKs on amount, month boundaries, recurrence, enums       |
| `2026_12_15_020100_create_property_cost_rooms_table` | Composite foreign keys to the cost and the room, so both stay in the property |

## Permissions

Page and list: `owner_statements.view`. Add, edit, stop, archive: `owner_statements.manage`. All routes also need `unit-owners` on and a live property.

## Frontend contract

| Method and URL                                       | Route name                     | Page component                 | Props                                                                                                                                                                             | Permission              |
| ---------------------------------------------------- | ------------------------------ | ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------- |
| `GET /p/{code}/finance/property-costs?month=YYYY-MM` | `finance.property-costs.index` | `finance/property-costs/index` | `costs: PropertyCostRowData[]`, `rooms: UnitOwnerRoomOptionData[]`, `categories`, `recurrences`, `scopes`, `allocations`, `currency: string`, `month: ?string`, `canManage: bool` | `owner_statements.view` |

Without `month` every cost is listed, archived ones included. With a month, only costs that apply to it. A bad month answers 404.

| Form route                              | Fields and rules                                                                                                                                                                                                         | On success                           | On refusal                                    |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------ | --------------------------------------------- |
| `POST finance.property-costs.store`     | `name` (120), `category`, `amount` (positive, up to 2 decimals), `recurrence`, `starts_on` (`YYYY-MM`), optional `ends_on` (monthly only), `scope`, `room_ids` (chosen units only), `allocation`, optional `notes` (300) | Redirect to the list, toast          | Field errors                                  |
| `PUT finance.property-costs.update`     | Same                                                                                                                                                                                                                     | Toast "updated" or "Nothing changed" | Archived cost refused                         |
| `POST finance.property-costs.stop`      | `month` (`YYYY-MM`, last month charged)                                                                                                                                                                                  | Toast                                | One-off, archived or before the start refused |
| `DELETE finance.property-costs.destroy` | none                                                                                                                                                                                                                     | Toast                                | Already archived refused                      |

## Results

Run in the worktree against `roommah_phase17_test`, after the last code edit:

- `php artisan test --compact tests/Feature/Owners tests/Unit/Owners tests/Arch`: 119 passed, 735 assertions.
- `vendor/bin/phpstan analyse --memory-limit=1G`: 0 errors.
- `vendor/bin/pint --dirty`, `npm run check`, `composer lint:check`, `git diff --check`: passed.
- The full suite was not rerun for this slice. It passed at the end of slice 1 (1289 tests). The full `composer ci:check` runs once after all slices.

## Open

- D-025: the extra sen goes to the lowest room ID. Needs the owner's confirmation.
- Editing a cost in a past month does not touch issued statements. Slice 3 shows them as out of date.
