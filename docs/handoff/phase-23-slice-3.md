# Phase 23 slice 3: Boats

## Built

- Boat timetable per route, departure fare, default vehicle and crew; dated sailings inherit the timetable until changed. Additional boats, independent trips and boat jobs use the shared transport runs table.
- Reservation boat legs assign a departure and optional sailing, set property-side times, preserve fare on same-departure moves, and lock capacity before booking. Dated sailing edits and resets keep guest times synchronized.
- Staff board, boarding ticks, notes, cancellation of empty sailings, and JSON/CSV/XLSX/PDF manifests. Contact data requires `guests.view`; manifests omit operational database IDs and identity numbers.
- A stay-date edit moves its boat legs to the new date's main sailing, or rolls back when no seat is available. Stay cancellation frees the seats and removes linked unposted fares. Meal counts use arrival/departure times only when Boats is enabled.

## Ported from estatell

| estatell                                                                                                | Roommah                                                                             | Change                                                                                                  |
| ------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| `CreateBoatDeparture`, `UpdateBoatDeparture`, `DepartureValues`                                         | `SaveBoatDeparture`, `BoatSchedule`, departure model                                | Kept property-scoped fares and timetable inheritance.                                                   |
| `StoreMainSailing`, `SaveSailing`, `AddSailingBoat`, `ResetDepartureDate`, `BoatSeats`, `BoatTransport` | `SaveBoatSailing`, `ResetBoatSailings`, `BoatSeats`, `ReserveBoatSeats`             | Implicit main sailing; booking requires available seats.                                                |
| `BoatBoard`, `BoatManifest` and styles                                                                  | `app/Services/Reports/BoatBoard*.php`, `BoatManifest.php`, boat manifest Blade view | Uses existing report renderer/export support; masked guest data.                                        |
| `SyncBoatTripsToStay`, `SetBoatTripTick`, `SetBoatTripNote`, `SaveBoatJob`                              | `SyncBoatStayDates`, `UpdateBoatTrip`, `SaveIndependentBoatRun`                     | Stay changes synchronize in the same transaction; job completion remains separate from guests.          |
| November shared transport migrations and `2026_12_04_005758`                                            | `2026_12_16_020400`–`020800`                                                        | Final departure/run shape including job checks, plus composite property keys. No legacy data migration. |
| Boat schedule, sailings, fare, trips and manifest tests                                                 | `tests/Feature/Transportation/Boat*Test.php`                                        | Ported timetable, seat, fare, date moves, board grouping, masking and database ownership behavior.      |

## Fixed while porting

| Problem                                                              | Fix                                                                       | Test                                                    |
| -------------------------------------------------------------------- | ------------------------------------------------------------------------- | ------------------------------------------------------- |
| Two reservations can race for the same last seat                     | Lock departure before counting; an independent sailing also locks its run | Two-process last-seat test; one booking and one refusal |
| A stay date could move onto a full sailing                           | Reject the stay edit within its transaction                               | Stay date rollback and subsequent successful move       |
| Foreign departure, crew or run references                            | Property-aware routing, validation and composite keys                     | `BoatDepartureTest`, `BoatSchemaTest`                   |
| Manifest could include guest identity and untrusted spreadsheet text | Explicit guest permission, no identity records, formula-safe export       | `BoatBoardTest`                                         |

## Behavior changes

- Seat limit is a refusal rather than a warning (D-028). Infants use a seat. A new date uses that date's main sailing; the guest can be moved to another boat from the board.
- Flag-off reads return 404. Flag-off stay edits do not run boat logic. Ordinary posted fares remain immutable; manual reversals still use the folio action.

## Frontend contract

All endpoints start at `/p/{property:code}`. Read board and manifest require `reservations.view`; sailing, trip and run writes require `reservations.manage`; route schedule requires `settings.manage`. Boat mode off: 404.

| Method and URL                                                                         | Route name                                       | Page or result                                                                                                                                                                            |
| -------------------------------------------------------------------------------------- | ------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET `/boats?date=&direction=`                                                          | `boats.index`                                    | `boats/index`; date, direction, groups, and timetable availability. Tabs: `both`, `in`, `out`, `other`.                                                                                   |
| GET `/boats/manifest?date=&direction=&format=&rowKeys[]=`                              | `boats.manifest`                                 | Grouped JSON or CSV/XLSX/PDF download; optional selected leg IDs.                                                                                                                         |
| GET/POST `/settings/transportation/routes/{transportRoute}/departures`                 | `settings.transportation.departures.index/store` | `settings/transportation/boat-schedule` with route, fares and departures; form: direction, leave/arrival `H:i`, optional pickup point, seats, fare, vehicle and ordered crew IDs, active. |
| PUT `/settings/transportation/routes/{transportRoute}/departures/{transportDeparture}` | `settings.transportation.departures.update`      | Same form. Crew lead is first entry.                                                                                                                                                      |
| POST `/boats/departures/{transportDeparture}/sailings/{date}`                          | `boats.sailings.store`                           | Edit implicit main or add second boat (`additional`, `vehicle_id`); optional times, pickup point, note, ordered crew IDs and cancellation flag.                                           |
| PUT/DELETE `/boats/departures/{transportDeparture}/sailings/{date}/{run?}`             | `boats.sailings.update/destroy`                  | PUT edits stored sailing. DELETE removes unoccupied additional run, or restores timetable when run omitted.                                                                               |
| POST `/boats/runs`, PUT `/boats/runs/{run}`                                            | `boats.runs.store/update`                        | Date, kind, leave time, vehicle, crew, pickup point, note; guests require direction and arrival time, jobs require job type and optional done flag.                                       |
| PATCH `/boats/trips/{leg}`                                                             | `boats.trips.update`                             | Optional `ticked` or nullable note. Does not check in a guest.                                                                                                                            |
| Reservation individual leg PUT                                                         | `reservations.units.transport.set`               | Scheduled boat requires `transport_departure_id`; optional `transport_run_id` selects a dated sailing. Row props add `departureId` and `runId`.                                           |

## Results

- Pint dirty and PHPStan passed, zero errors.
- Transportation: 43 passed, 348 assertions, including the real last-seat race.
- Meals: 37 feature and 5 unit passed. Front Desk stay edits/cancellation: 5 passed. Reservation change regression: 5 passed. Architecture: 9 passed.
- `composer audit`: no advisories.

## Open

- This slice selects boat legs on the reservation Transport tab; no changes to frontend pages.
- The shared transport job schema is ready for Road run assignment in the next slice.
