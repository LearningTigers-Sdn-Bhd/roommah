# Phase 14 slice 5: performance reports and final audit

## Built

- Occupancy uses the closed business date snapshot and calculates the open day live.
- History and forecast combine posted folio amounts with quotes for unposted stays and extras.
- On the books shows room supply, arrivals, departures, group arrivals, occupied nights and booked revenue by stay date.
- Booking changes shows signed movements for new bookings, date changes, cancellations and no-shows.
- Booking performance groups bookings by room type, source, rate plan, status or property-local booking date.
- Occupancy and forecast charts use daily points up to 62 days and monthly points for longer ranges. Revenue charts show transaction codes and periods.

## Ported from estatell

Compared against `352deaf75`. Paths are relative to `app/Services/Reports` unless noted.

| estatell file                                                                 | Roommah file                                                                                                   | Change                                                                        |
| ----------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| `OccupancyReport.php`, `RoomSupply.php`, `BlockedUnitCounts.php`              | Same names                                                                                                     | Use Roommah business dates, snapshots and room blocks.                        |
| `HistoryForecastReport.php`, `ChargeForecast.php`                             | Same names and `HistoryForecastMoney.php`                                                                      | Reuse the posting quote services. Split the ledger buckets from presentation. |
| `RoomsOnBooksReport.php`, `BookedNightCounts.php`, `BookedMovementCounts.php` | `OnTheBooksReport.php` and both counters                                                                       | Use the overnight units that hold inventory.                                  |
| `BookingChangesReport.php`                                                    | Same name and `BookingMovement.php`                                                                            | Scope activity and units to the property. Read early departure keys.          |
| `BookingPerformanceReport.php`, `BookingPerformance/*`                        | `BookingPerformanceReport.php`, `BookingPerformanceGrouping.php`, `app/Data/Reports/BookingPerformanceRow.php` | Collect distinct reservation IDs per group on the server.                     |
| `RoomStatsChart.php`, `RevenueChart.php`                                      | Same names                                                                                                     | Compute points from the filtered rows and use exact decimal totals.           |

## Left out

The owner builds the pages and chart controls. This port covers the five performance definitions in the registry. Separate room-type occupancy pages, overview cards and additional grouping tabs from estatell are outside this set. City ledger payments and later hotel extras stay with their own phases.

## Fixed while porting

| ID or new | Problem                                                                                   | Fix                                                                                                                 | Test                                           |
| --------- | ----------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------- |
| SEC-04    | Guest text could run as a formula.                                                        | Route spreadsheet headers and text through `SpreadsheetCell`. Preserve signed amounts.                              | `ReportFrameworkTest`, `ReportSpreadsheetTest` |
| Audit     | Selected payment keys and malformed IDs caused PostgreSQL errors.                         | Validate the numeric range, accept the payment prefix and query the numeric ID.                                     | `MoneyReportsTest`, `GuestReportsTest`         |
| Audit     | Discounts under a separate code could reduce both room and other revenue.                 | Derive other revenue from the non-tax ledger total less net room and food revenue.                                  | `MoneyReportsTest`                             |
| Audit     | Booking counts depended on a previous call and the wrong day could be used near midnight. | Derive totals from selected rows and use the property timezone.                                                     | `PerformanceReportsTest`                       |
| Audit     | Two days at 50% could display as a 100% month.                                            | Recompute monthly rates from the underlying counts and revenue.                                                     | `PerformanceReportsTest`                       |
| Audit     | Guest, payment and ledger spreadsheets loaded every detail row before output.             | Read 250 records per batch, retain sort keys and offsets and spill rows to automatic temporary storage above 2 MiB. | `ReportSpreadsheetTest`                        |

## Behavior changes

A range with only `to` uses that day for both ends. Money stays in exact decimal form through calculation, sorting, chart data and CSV. The XLSX writer converts short decimal amounts to its numeric cell type at encoding only. Larger amounts remain text to preserve digits.

## Frontend contract

| Method and URL                            | Route name     | Page component | Props (Data class) | Permission     |
| ----------------------------------------- | -------------- | -------------- | ------------------ | -------------- |
| `GET /p/{property:code}/reports/{report}` | `reports.show` | `reports/show` | `ReportPageData`   | `reports.view` |

The new slugs are `occupancy`, `history-forecast`, `on-the-books`, `booking-changes` and `booking-performance`. Use `chart.series[].points` for occupancy and forecast, and `chart.codes` and `chart.periods` for revenue. Other reports return a null chart. Each point has a label and value.

| Form route                                        | Fields and rules                                                                                                                                 | On success                                   | On refusal          |
| ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------- | ------------------- |
| `reports.show`                                    | Inclusive `from` and `to` up to 366 days. Booking performance accepts `group` of `room_type`, `source`, `rate_plan`, `status` or `booking_date`. | Sorted page with totals for the filtered set | Field errors or 403 |
| `POST reports.pdf` and `POST reports.spreadsheet` | Same filters, optional `sort` and up to 500 `rowKeys`. Spreadsheet requires `format` of `csv` or `xlsx`.                                         | Inline PDF or download with selected totals  | Field errors or 403 |

Shared layout actions require `settings.manage`. The three legal definitions also require `guests.view-documents`. Export logging records counts and filters without document numbers.

## Results

The audit covered all five slices from `fb12aa1`, including property isolation, permissions, formula handling, ledger reconciliation and query counts. Local PostgreSQL tests ran in disposable databases.

```text
{"tool":"pint","result":"passed"}
{"tool":"phpstan","result":"passed","errors":0}
{"tool":"pest","result":"passed","tests":1113,"passed":1113,"assertions":9628,"duration_ms":190341}
Reports and architecture after adding the two-property performance regression
{"tool":"pest","result":"passed","tests":88,"passed":88,"assertions":406,"duration_ms":28468}
composer audit
No security vulnerability advisories found.
```

## Open

No frontend or production data was exercised. Browser layout and branded print presentation remain with the owner. PDF rendering and grouped or legal reports still build their calculated result sets in memory. The spill test covers spreadsheet output, not production-scale PDF rendering. Historical date-change events without a previous amount cannot supply a revenue difference.

## Follow-up: reports found missing after audit

A later review compared the registry with estatell and found five reports that no phase owned. They are added on the same framework, so they use the shared page, PDF, spreadsheet, layout and export-log routes with no new route.

| Slug                     | Dates                 | Rows                                                                                                                            |
| ------------------------ | --------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| `night-audit-history`    | `from`/`to`, 366 days | One per audit run: status, trigger, run by, times, open and all exceptions. Occupancy and room revenue only for a Completed run |
| `occupancy-by-room-type` | `from`/`to`, 366 days | One per room type: available and sold nights, occupancy. Closed dates read `daily_room_type_statistics`, the open date is live  |
| `housekeeping-log`       | `from`/`to`, 31 days  | One per cleaning: room, housekeeper, in, out, minutes. Row keys are cleaning ids                                                |
| `housekeeping-items`     | `date`                | Add-ons of "Show to housekeeping" charge items: Set up, In room or Remove for the date                                          |
| `cash-up`                | `from`/`to`, 366 days | One per staff member and payment method: count, in, out (refunds), net. Net equals the Payments total                           |

The housekeeping tasks list is not a separate report: the phase 12 print sheet (`housekeeping.print`) is that list for the housekeeping date. estatell's `guests` and `reservations` keys are only column layouts of list pages. Roommah already has the reservation CSV export.

`ReportFiltersRequest` now reads `date`, `from`, `to` and `group` from the validated input only.

Tests: `tests/Feature/Reports/OperationsReportsTest.php`. They were not run locally because other sessions were using the shared test database. CI runs them.
