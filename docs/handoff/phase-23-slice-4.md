# Phase 23 slice 4: Transfers

## Built

- Single and batch van assignment by date, direction, pickup time, vehicle and driver; one optional guide per run. Road transfer parts keep their own route, charge and handover note. Changing pickup time or stay date moves the leg to the matching run without changing its fare. Removing a leg or cancelling its stay clears an empty run.
- Van jobs: date, time, kind, assigned van and staff; completed jobs must be reopened before editing or deleting. Past jobs can be marked done, but not edited or deleted.
- Transfer board with list and van views, per-run seats and overlap warnings, plus a permission-filtered manifest. Road legs can serve day-use stays without changing their room times.

## Ported from estatell

| estatell                                                                                                   | Roommah                                                        | Change                                                                                                                 |
| ---------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| `AssignTransfer`, `AssignTransferRun`, `PlaceTransferOnRun`, `SyncTransfersToStay`, `SetTransportRunGuide` | `AssignTransferRun`, `PlaceTransferOnRun`, `SyncRoadStayDates` | One property lock protects find-or-create and empty-run cleanup. No price recompute for assignment or date/time moves. |
| `SetTransportLegs`, `SetTransferTick`, `SetTransferNote`                                                   | `SetTransportLegs`, `UpdateTransportTrip`                      | Batch transaction and a shared boat/road leg note and tick command.                                                    |
| `SaveVanJob`, `DeleteVanJob`, `SetVanJobDone`                                                              | Actions of same names                                          | Scoped to road jobs; explicit completion write.                                                                        |
| Transfer board and manifest                                                                                | `app/Services/Reports/Transfer*.php`                           | Shares the report output layer; manifests do not export internal IDs.                                                  |
| December `2026_12_04_005758`, `2026_12_09_034040`                                                          | Transport creates from preceding slices                        | Road job and sorted leg part constraints are already in the schema. No new migration.                                  |

## Fixed while porting

| Problem                                                     | Fix                                                                                | Test                                                         |
| ----------------------------------------------------------- | ---------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| A batch could partly save or accept an ID from elsewhere    | Verify and lock local selected units and legs, then write in one transaction       | Foreign and closed assignment; invalid later part rolls back |
| Editing a dated stay or transfer could strand a run         | Reschedule inside the stay or leg transaction and remove the previous run if empty | Date and pickup-time tests                                   |
| Driver and guest details can leak through mixed-mode boards | Mode/property-scoped reads and `guests.view` masks for manifest guest fields       | Transfer board and manifest tests                            |

## Behavior changes

Run guides follow D-029. Transfer seats and overlapping runs warn rather than refusing assignment, matching estatell's road behavior. Boat capacity remains a hard limit.

## Frontend contract

Paths start at `/p/{property:code}`. Transfers need Road mode. Reads require `reservations.view`; writes require `reservations.manage`.

| Method and URL                                           | Name                              | Request or props                                                                                                                                                   |
| -------------------------------------------------------- | --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| GET `/transfers?date=&view=`                             | `transfers.index`                 | `transfers/index`: `date`, `today`, `isPast`, `view` (`list` or `vans`), `groups`, `jobs`, `vehicles`, `crew`, `jobTypes`, `hasRoutes`, `summary`, `can`.          |
| GET `/transfers/manifest?date=&format=&rowKeys[]=`       | `transfers.manifest`              | Defaults to business date and JSON; supports `csv`, `xlsx`, `pdf` and optional selected leg IDs.                                                                   |
| PUT `/transfers/run`, PUT `/transfers/{transfer}/assign` | `transfers.run/assign`            | Bulk `leg_ids` (max 100); single path supplies ID. Nullable `vehicle_id`, `driver_id`, `guide_id`, `pickup_time` (`H:i`). No van and no driver removes assignment. |
| PATCH `/transfers/legs/{leg}`                            | `transfers.legs.update`           | Optional `ticked` boolean or `note` up to 200 characters.                                                                                                          |
| POST `/transfers/jobs`, PUT `/transfers/jobs/{run}`      | `transfers.jobs.store/update`     | Date (create only), `job_type`, `leaves_at` (`H:i`), optional `vehicle_id`, `driver_id`, `guide_id`, `note`. Note required for `other`.                            |
| DELETE `/transfers/jobs/{run}`                           | `transfers.jobs.destroy`          | No body; job must be open and not past.                                                                                                                            |
| PATCH `/transfers/jobs/{run}/done`                       | `transfers.jobs.done`             | Required `done` boolean. Idempotent.                                                                                                                               |
| PUT `/reservations/{reservation}/transport`              | `reservations.transport.set-many` | `legs` (max 100), each with `unit`, `mode`, `direction`, `part` and the individual-leg fields. Null `charge_type` removes that part.                               |

## Results

- Transportation: 64 passed, 673 assertions on the isolated PostgreSQL test database.
- Front Desk stay edits/cancellation: 5 passed, 48 assertions. Checkout/settlement: 5 passed, 56 assertions. Reservation edits: 5 passed, 80 assertions.
- Architecture: 9 passed. Pint dirty and PHPStan passed, zero errors. Composer audit found no advisories.

## Open

- Assignment uses existing vehicles and crew. Add them in Transportation settings before assigning.
- No frontend changes.
