# Phase 13 slice 3 — Daily statistics and dashboard

## Built

- The audit writes daily_statistics, daily_room_type_statistics and daily_revenue in the same transaction as the snapshot checkpoint. Close verifies the property/date total. Each breakdown adds its own room type or transaction code to the unique property/date key.
- PostgreSQL guards allow writes only during Auditing and prevent moving rows to a different business date. Retry replaces missing or obsolete aggregates for the owned date. No ledger rows change.
- NightAuditServiceProvider binds the writer and the historical dashboard provider. The latter joins only closed dates, omits missing dates and returns paid inventory separately from total occupancy.

## Ported from estatell

| Source at 352deaf75                                                            | Roommah                                                       | Change                                                                           |
| ------------------------------------------------------------------------------ | ------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| Actions/NightAudit/SnapshotStatistics, Steps/SnapshotStatisticsStep            | Actions/NightAudit/SnapshotStatistics, existing RunNightAudit | Guarded by the running attempt, row locks and step status                        |
| Services/NightAudit/StatisticsCalculator, Services/Reports/RoomTypeNightCounts | Services/NightAudit/StatisticsCalculator                      | Batch availability, actual room or bed, net events per unit and separate day use |
| Services/Reports/DailyRevenueQuery                                             | Services/NightAudit/DailyRevenueQuery                         | Single grouped query for posting-date totals and net room and day-use amounts    |

## Left out

Report pages and exports belong to Phase 14. No historical estimates or backfill.

## Fixed while porting

| Problem                                                     | Fix                                       | Test                                                                    |
| ----------------------------------------------------------- | ----------------------------------------- | ----------------------------------------------------------------------- |
| A breakdown failure could leave partial history             | Transactional snapshot and retry          | SnapshotStatisticsTest forces a breakdown constraint failure            |
| Closed figures could drift                                  | Database guards and closed-only dashboard | SnapshotStatisticsTest checks a forbidden update and a foreign property |
| Repeated test schema creation retained the trigger function | Replace the function on migration         | Repeated migrations in testing                                          |

## Behavior changes

Check-in, checkout and no-show counts account for undo and reinstatement events on the same business date. Complimentary units count toward occupancy and stay out of the ADR denominator. Corrections can make revenue negative.

## Frontend contract

No new routes, permissions or request fields. The existing night-audit sheet can now report execution_available=true. Dashboard performance uses the existing contract. Missing history still gives null KPIs.

## Results

- SnapshotStatisticsTest passed 4 tests and 47 assertions. The calculator issued the same query count after adding ten rooms.
- Pint passed. PHPStan reported zero errors. npm check and types:check passed. Composer audit found no advisories.
- composer ci:check passed with 1,017 tests and 9,084 assertions.

## Open

Scheduling and outcome delivery follow in Slice 4. The auditor owns sign-off.
