# Phase 23 slice 2: Transport setup

## Built

- Property flag `transportation` stores enabled `boat` and `road` modes. Empty disables the module without removing data.
- Settings for two-way routes, per-guest and per-trip fares, vehicles and crew. Routes and crew are archived with soft deletion.
- Reservation Transport tab and individual leg edits. A leg writes its unposted fare through reservation add-ons in the same transaction. Existing posted charges stay on the folio. Party edits sync per-guest fares only for enabled modes.

## Ported from estatell

| estatell                                                                                            | Roommah                                                                                 | Change                                                                                                                      |
| --------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| Transportation settings actions, route usage, fare queries and controllers                          | `app/{Actions,Services,Http/Controllers}/Transportation`                                | Boat and road use one catalogue. Property-scoped bindings reject foreign records and disabled modes.                        |
| `SetTransportLeg`, `ClearTransportLeg`, `SyncLegCharge`, `ResyncLegCharges`, `ReservationTransport` | Actions and services of the same names, with `TransportStayExtraSync` for party changes | Stay write and fare sync share one transaction. A note edit keeps the reserved fare.                                        |
| `2026_12_01_072805`, `2026_12_01_073926`, `2026_12_09_034040`                                       | `2026_12_16_020000` through `2026_12_16_020300`                                         | Final shape includes soft deletion, partial name indexes, part and handover. Composite foreign keys scope routes and stays. |
| Transportation feature, route settings, Transport tab and fare behavior                             | `TransportSetupTest`, `TransportLegTest`                                                | Covers the settings and individual-leg paths in this slice; departure/run cases belong to Boats and Transfers.              |

## Fixed while porting

| Problem                                                                                          | Fix                                                                      | Test                                                          |
| ------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------ | ------------------------------------------------------------- |
| A disabled mode's vehicle or route could still be reached by ID                                  | Scoped bind checks property and mode                                     | `TransportSetupTest`, disabled-mode and foreign-vehicle cases |
| Note-only saves rebuilt unposted fares at today's catalogue price                                | Sync only when the charge type or route changes                          | `TransportLegTest`, original fare case                        |
| Disabling Transportation did not stop its side effects on party edits                            | Scope sync to enabled modes                                              | `TransportLegTest`, disabled and enabled party-change cases   |
| The test of a second tenant constraint ran after a failed SQL statement poisoned the transaction | Isolate each invalid write in a savepoint and assert its constraint name | `TransportSetupTest`, database scope case                     |

## Behavior changes

The settings and reservation pages use Roommah Inertia components. Setup accepts vehicle and crew configuration without exposing them on disabled routes. No POS paths ported.

`TransportationServiceProvider` registers model aliases for activity subjects, property-scoped bindings and the synchronous Reservation hook. The binding placement removes `HasHotelExtraRelations` rather than using a trait to get around the model size limit. `bootstrap/providers.php` loads the provider. `bootstrap/app.php` registers `transportation`, needed for mode-aware 404s. `routes/admin/hotel-extras.php` keeps the Meals toggle's method, URL, name and 2FA middleware unchanged.

## Frontend contract

All staff endpoints below start at `/p/{property:code}`. Transportation off: 404.

| GET                                                | Route name                               | Page                               | Props                                                                     | Permission          |
| -------------------------------------------------- | ---------------------------------------- | ---------------------------------- | ------------------------------------------------------------------------- | ------------------- |
| `/settings/transportation/routes`                  | `settings.transportation.routes.index`   | `settings/transportation/routes`   | `routes: TransportRouteData[]`, `modes`, `perPersonFares`, `privateFares` | `settings.manage`   |
| `/settings/transportation/routes/{transportRoute}` | `settings.transportation.routes.show`    | `settings/transportation/route`    | `route: TransportRouteData`, `perPersonFares`, `privateFares`             | `settings.manage`   |
| `/settings/transportation/fares`                   | `settings.transportation.fares.index`    | `settings/transportation/fares`    | `fares: TransportFareData[]`                                              | `settings.manage`   |
| `/settings/transportation/vehicles`                | `settings.transportation.vehicles.index` | `settings/transportation/vehicles` | `vehicles: TransportVehicleData[]`, `modes`                               | `settings.manage`   |
| `/settings/transportation/crew`                    | `settings.transportation.crew.index`     | `settings/transportation/crew`     | `crew: TransportCrewMemberData[]`                                         | `settings.manage`   |
| `/reservations/{reservation}/transport`            | `reservations.transport`                 | `reservations/transport`           | `reservationId`, `rows: TransportLegRowData[]`, `modes`, `chargeTypes`    | `reservations.view` |

| Write                                                                                 | Fields and rules                                                                                                                                                                                                                                 | Result                                                                     |
| ------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------- |
| POST routes; PUT `routes/{transportRoute}`                                            | `mode` on create, `name`, `place`, optional `minutes`, `seats`, `per_person_charge_item_id`, `private_charge_item_id`, `default_vehicle_id`. Choices scoped to property and required mode or charging unit.                                      | Show route; invalid fields return form errors.                             |
| PUT `routes/{transportRoute}/available`; DELETE `routes/{transportRoute}`             | `active` for switch. Cannot delete a route on an open booking.                                                                                                                                                                                   | Back or routes index; refusal toast.                                       |
| POST fares; PUT `fares/{chargeItem}`                                                  | `name`, `code`, `charging_unit` (`per_guest` or `per_item`), positive `default_amount`, optional `allow_override`, `active`, `tax_ids`, `child_prices`.                                                                                          | Back; validation errors or refusal toast.                                  |
| POST vehicles; PUT `vehicles/{transportVehicle}`                                      | `mode` on create, `name`, optional `registration`, `seats`, `active`.                                                                                                                                                                            | Vehicles index; validation errors.                                         |
| POST crew; PUT or DELETE `crew/{transportCrewMember}`                                 | `name`, optional `phone`, `works_for`, `active`.                                                                                                                                                                                                 | Crew index; validation errors.                                             |
| PUT or DELETE `/reservations/{reservation}/units/{unit}/transport/{mode}/{direction}` | Mode `boat` or `road`; direction `in` or `out`. PUT: `charge_type`, `transport_route_id`, `time` (`H:i`), optional `part`, `flight_number`, `bags`, `note`, `handover_note`. DELETE: `part` query defaults to 1. Requires `reservations.manage`. | Transport tab; error toast on refusal, warning when a posted fare remains. |
| POST `/admin/properties/{property}/transportation/feature`                            | `modes: ('boat'                                                                                                                                                                                                                                  | 'road')[]`, platform admin and 2FA.                                        | Admin property page. |

## Results

Worktree `roommah-extras`, branch `feat/hotel-extras`, PostgreSQL `db_roommah_extras_test` confirmed by `current_database()`.

- Pint dirty: passed.
- PHPStan: passed, zero errors.
- Transportation: 18 passed, 124 assertions.
- Meals: 37 feature tests, 182 assertions; 5 unit tests, 8 assertions. `route:list --name=meal` showed all four routes.
- Reservation change regressions: 5 passed, 80 assertions. Architecture: 9 passed, 9 assertions.
- `composer audit`: no advisories.
- Cut-list scan: two existing ArrivalImport guard and test hits, no new hits.

## Open

- Boats add departure/sailing assignment, capacity, meal-time trimming and the boat board. Transfers add runs, assignment and integrated multi-leg operations. Those features are not included in the setup checks.
- Keep the shared bootstrap and admin routes when rebasing onto City Ledger. No frontend files changed.
