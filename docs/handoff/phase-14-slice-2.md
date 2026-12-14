# Phase 14 slice 2: daily and guest reports

## Built

- Arrivals, Departures, In-house, Checked out, House status and the Daily report overview.
- A Guest list page with four tabs (Arrivals, In-house, Departures, Checked out), each tab its own report with its own layout and exports, and a count per tab from one `COUNT` query each.
- Daily report page with the Overview cards: revenue accrual (bookings with revenue, charges, adjustments, net) and cashier activity (movements, collected, refunded, net at desk).
- Shared `UnitStayRow`, `UnitColumns` and `UnitReportRows`: one row class for the four unit reports, so their money and remark rules cannot drift.
- `RevenueLedger`: the single definition of "revenue lines" for the money reports (payments and the Opening balance code out, posting date).
- `UnitRoomLabels`: the room or bed label of each unit's first, last or dated night in one query.
- `HouseStatusRows`: the grouping and ordering of the House status tiles (time out, time in, room move, stay-over, management block), split from the report class to keep it under the file limit.
- A report can keep its own row order (`fixedOrder()`), so the House status headers do not sort.

## Ported from estatell

| estatell file                                                                                              | Roommah file                            | Change                                                                                       |
| ---------------------------------------------------------------------------------------------------------- | --------------------------------------- | -------------------------------------------------------------------------------------------- |
| `Services/Reports/ArrivalsReport.php`, `DeparturesReport.php`, `InHouseReport.php`, `CheckedOutReport.php` | same names                              | One shared `UnitStayRow` instead of four row classes; boats and transfers left out           |
| `Data/Reports/ArrivalRow.php`, `DepartureRow`, `InHouseRow`, `CheckedOutRow`                               | `Data/Reports/UnitStayRow.php`          | One class with every column key; a report lists only the columns it shows                    |
| `Services/Reports/UnitReportRows.php`                                                                      | same name                               | Reservation money looked up once per reservation; the total row counts each reservation once |
| `Services/Reports/HouseStatusReport.php` (342 lines)                                                       | `HouseStatusReport` + `HouseStatusRows` | Grouping, ordering and queries moved to `HouseStatusRows`; boats replaced by expected times  |
| `Services/Reports/DailyOverview.php`                                                                       | `DailyOverview`                         | Cards only; the money tabs read the money reports                                            |
| `Services/Reports/GuestListCounts.php`                                                                     | same name                               | Four `COUNT` queries on the same rules                                                       |
| `Http/Controllers/Reports/GuestListController.php`, `DailyReportController.php`                            | same names                              | Counts and cards only; the money tabs come with slice 3                                      |
| `Enums/TabbedReport.php`                                                                                   | `Enums/Reports/GuestListTab.php`        | One enum for the guest list tabs, mapping a `?tab` to its report key                         |

## Left out

- Boat, transfer, pick-up and drop-off columns: the Transportation module arrives in phase 23.
- Meal plan and package remarks: meals arrive in phase 23.
- House status printing: housekeeping print belongs to phase 12 and is already built; the report is the table view only.
- Daily report Revenue, Charges and Cashier activity tabs: they read the money reports of slice 3.
- estatell's redirect routes for `reports.arrivals`, `reports.departures` and `reports.in-house`: Roommah never had them.

## Fixed while porting

| ID  | Problem                                                                                   | Fix                                                               | Test                                           |
| --- | ----------------------------------------------------------------------------------------- | ----------------------------------------------------------------- | ---------------------------------------------- |
| new | estatell's four unit row classes could drift (each had its own money formatting)          | One `UnitStayRow` and one `UnitColumns`                           | `GuestReportsTest` money and remark assertions |
| new | A multi-unit booking counted its money three times in a total row if the rows were summed | `UnitReportRows::moneyTotals()` counts each reservation once      | `GuestReportsTest` multi-unit test             |
| new | estatell's House status ran a query per unit for the room label                           | `HouseStatusRows` loads every night and every remark in one query | `GuestReportsTest` query-count test            |
| new | A day use showed a night count of 0 with no explanation                                   | The Nights column shows `Day use · 10:00–14:00`                   | `GuestReportsTest` day-use test                |
| new | The Daily report overview was not reconciled with Completed payments                      | Only Completed payments count; refunds subtract                   | `GuestReportsTest` overview test               |

## Behavior changes

- In-house uses the room or bed of the report date; Arrivals the first night; Departures and Checked out the last night. estatell did the same.
- House status has no boat grouping: a leaving unit groups by its expected departure time and an arriving unit by its expected arrival time.
- The Guest list page and the Daily report page are new routes (`reports.guest-list`, `reports.daily-report`); the individual reports keep their own routes.

## Frontend contract

| Method and URL                                     | Route name             | Page component         | Props (Data class)                                     | Permission           |
| -------------------------------------------------- | ---------------------- | ---------------------- | ------------------------------------------------------ | -------------------- |
| `GET /p/{property}/reports/arrivals`               | `reports.show`         | `reports/show`         | `ReportPageData`                                       | `reports.view`       |
| `GET /p/{property}/reports/departures`             | `reports.show`         | `reports/show`         | `ReportPageData`                                       | `reports.view`       |
| `GET /p/{property}/reports/in-house`               | `reports.show`         | `reports/show`         | `ReportPageData` (`oneDate`)                           | `reports.view`       |
| `GET /p/{property}/reports/checked-out`            | `reports.show`         | `reports/show`         | `ReportPageData`                                       | `reports.view`       |
| `GET /p/{property}/reports/house-status`           | `reports.show`         | `reports/show`         | `ReportPageData` (`oneDate`, fixed order)              | `reports.view`       |
| `GET /p/{property}/reports/guest-list?tab=arrivals | in-house               | departures             | checked-out`                                           | `reports.guest-list` | `reports/guest-list` | `ReportPageData` + `tabs[].count` + `tab` | `reports.view` |
| `GET /p/{property}/reports/daily-report`           | `reports.daily-report` | `reports/daily-report` | `overview`, `filters`, `businessDate`, `canEditLayout` | `reports.view`       |

Exports and layouts use the shared `{report}` routes, so a tab exports with its own key (`arrivals`, `in-house`, `departures`, `checked-out`).

| Form route               | Fields and rules                                                | On success          | On refusal         |
| ------------------------ | --------------------------------------------------------------- | ------------------- | ------------------ |
| guest list / report page | `from`, `to` (or `date` for In-house and House status), `group` | Rows and tab counts | 422 on `to`/`from` |
| daily report             | `from`, `to` (366 days)                                         | Overview cards      | 422 on `to`/`from` |

## Results

- `vendor/bin/pint --dirty --format agent`: passed (formatting fixed).
- `vendor/bin/phpstan analyse --memory-limit=1G`: passed, 0 errors.
- `php artisan test --compact`: 1,067 tests, 9,407 assertions, all passed.
- `composer audit`: no advisories.

## Open

- The owner builds `reports/show`, `reports/guest-list` and `reports/daily-report`.
- The House status PDF uses the shared table view; estatell's banner and tile layout is not ported.
- Boat, transfer and meal columns wait for phase 23.
