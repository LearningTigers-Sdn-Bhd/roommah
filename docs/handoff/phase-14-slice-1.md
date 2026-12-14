# Phase 14 slice 1: report framework

## Built

- A report registry of one small definition class per report (`ReportKey` is a plain slug enum; label, category, columns, filters and rows live in the class).
- Shared report contracts: `ReportDefinition`, `HasTotals`, `ReportColumn`, `ReportLayoutData`/`ReportLayoutColumnData`, `ReportRow`, `ReportTotals`, `ReportFilters`.
- `report_layouts` and `report_layout_columns` tables, `ReportLayout`/`ReportLayoutColumn` models, and the resolver that merges a saved layout with the code columns.
- Layout save, reset and preview (real PDF of the unsaved draft), all behind `settings.manage` on top of `reports.view`.
- Validated filters: `from`/`to` (or `date` for a one-date report), `group`, the report's longest range and an end-before-start refusal, all as field errors and never a 500.
- Server-side sorting and paging by visible column key; blank values sort last.
- PDF export on one shared hardened view; CSV and XLSX exports streamed row by row.
- `Support\SpreadsheetCell` rewritten: formula text (`=`, `+`, `-`, `@`, tab, carriage return, also after leading spaces) is prefixed; genuine numbers and money stay numbers. Used by every spreadsheet path.
- Export activity logging (`report.exported`, no row values) and identity export logging (`report.exported_identity_numbers`, no identity values).
- Shared report availability middleware: unknown report or a report not open for the property → 404; a report that needs the document permission → 403.
- `reports.view` added to the Finance default role.

## Ported from estatell

| estatell file                                                                       | Roommah file                                                    | Change                                                                     |
| ----------------------------------------------------------------------------------- | --------------------------------------------------------------- | -------------------------------------------------------------------------- |
| `Enums/ReportKey.php` (1,191 lines)                                                 | `Enums/Reports/ReportKey.php` + one definition class per report | Split into small definitions; enum holds only slugs                        |
| `Data/Reports/ReportColumn.php`                                                     | `Data/Reports/ReportColumn.php`                                 | Dropped feature/transport/sell-unit hooks not used yet                     |
| `Data/Reports/ReportLayout*`, `ReportTotals`, `ReportRow`, `ReportFilters`          | same names in `Data/Reports`                                    | Fewer optional filters; only the ones the phase needs                      |
| `Services/Reports/ReportLayoutResolver.php`                                         | `Services/Reports/ReportLayoutResolver.php`                     | Dropped tax-column anchoring and feature-gated columns                     |
| `Services/Reports/ReportPage.php`                                                   | `Services/Reports/ReportPage.php`                               | Sorts on typed `values()`, so a money column sorts as a number             |
| `Services/Reports/ReportPdf.php`, `ReportSpreadsheet.php`                           | same names                                                      | One spreadsheets package (`spatie/simple-excel`), temp file always cleaned |
| `Http/Controllers/Reports/ReportExportController.php`, `ReportLayoutController.php` | same names                                                      | One page controller for every key; exports re-read rows and log            |
| `Http/Middleware/EnsureReportIsAvailable.php`                                       | `Http/Middleware/EnsureReportIsAvailable.php`                   | Also answers 403 for the identity reports                                  |
| `Actions/Reports/UpdateReportLayout.php`, `ResetReportLayout.php`                   | same names                                                      | Activity entries carry `property_id` (estatell had none)                   |

## Left out

- estatell's `ReportsNavigation`, `ReportsController` and every report page controller: the owner builds pages; one `reports.show` route serves every key.
- Tax columns anchored before Adjustments, feature-gated columns and the boat/transfer/meal/facility/agent reports: those modules arrive later.
- estatell's `report.exported` entry did not exist; only the identity export was logged. Both are logged here so every export is auditable.

## Fixed while porting

| ID     | Problem                                                                                                    | Fix                                                                                                                                       | Test                                                              |
| ------ | ---------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| SEC-04 | Exports did not guard formula text; a guest name beginning `=` ran as a formula when staff opened the file | One `Support\SpreadsheetCell` used by CSV, XLSX and the arrival template; also protects after leading spaces; numeric values stay numbers | `ReportFrameworkTest` CSV and XLSX tests, `SpreadsheetCell` cases |
| new    | estatell's layout activity entry had no `property_id`, so it could not be found by property                | The entry is performed on the property                                                                                                    | `ReportFrameworkTest` layout test                                 |
| new    | A report export wrote no audit entry, so data could leave unrecorded                                       | `LogReportExport` on every PDF/spreadsheet/preview                                                                                        | `ReportFrameworkTest` export log test                             |
| new    | A malformed or oversized date answered 500 on a JSON request                                               | Form request returns field errors                                                                                                         | `ReportFrameworkTest` invalid dates                               |
| new    | `ReportPage` sorted money as text ("9.00" after "10.00")                                                   | Sort reads typed `values()`                                                                                                               | Sort covered by the layout/page test                              |

## Behavior changes

None vs estatell for this slice: there was no reports UI in Roommah yet. The exports now log and the CSV/XLSX cell protection applies to the existing reservation and arrival-import exports too.

## Frontend contract

| Method and URL                                       | Route name               | Page component | Props (Data class) | Permission                         |
| ---------------------------------------------------- | ------------------------ | -------------- | ------------------ | ---------------------------------- |
| `GET /p/{property}/reports/{report}`                 | `reports.show`           | `reports/show` | `ReportPageData`   | `reports.view`                     |
| `POST /p/{property}/reports/{report}/pdf`            | `reports.pdf`            | - (PDF)        | -                  | `reports.view`                     |
| `POST /p/{property}/reports/{report}/spreadsheet`    | `reports.spreadsheet`    | - (file)       | -                  | `reports.view`                     |
| `PUT /p/{property}/reports/{report}/layout`          | `reports.layout.update`  | -              | -                  | `reports.view` + `settings.manage` |
| `DELETE /p/{property}/reports/{report}/layout`       | `reports.layout.destroy` | -              | -                  | `reports.view` + `settings.manage` |
| `POST /p/{property}/reports/{report}/layout/preview` | `reports.layout.preview` | - (PDF)        | -                  | `reports.view` + `settings.manage` |

`ReportPageData`: `report`, `title`, `category`, `layout` (orientation + columns), `columns`, `rows` (`key`, `cells`), `pagination`, `totals`, `filters`, `sort`, `maxRangeDays`, `oneDate`, `canEditLayout`, `canExport`, `currency`, `businessDate`, `note`, `orientationOptions`, `groupOptions`, `tabs`.

| Form route        | Fields and rules                                                                                      | On success                 | On refusal                 |
| ----------------- | ----------------------------------------------------------------------------------------------------- | -------------------------- | -------------------------- |
| layout update     | `from`/`to` or `date`, `group`, `orientation` (portrait/landscape), `columns[]` (key, visible, align) | Redirect back with a toast | 422 on `columns`/`to`      |
| layout preview    | same                                                                                                  | PDF opens inline           | 422                        |
| pdf / spreadsheet | `from`/`to` or `date`, `group`, `sort`, `rowKeys[]` (≤500), `format` (csv/xlsx)                       | PDF or file download       | 422 on the dates or format |

## Results

- `vendor/bin/pint --dirty --format agent`: fixed, no remaining style errors.
- `vendor/bin/phpstan analyse --memory-limit=1G`: `passed`, 0 errors.
- `php artisan test --compact`: 1,052 tests, 9,336 assertions, all passed (includes 17 new report tests).
- `composer audit`: `No security vulnerability advisories found.`

## Open

- Only the Arrivals report exists in the registry; slices 2 to 5 add the rest.
- The owner builds `reports/show`; the page props are the contract above.
- PDF letterhead and printing settings integration (estatell used `PrintedPdf`) is not ported; the shared view prints the property name, title and dates.
