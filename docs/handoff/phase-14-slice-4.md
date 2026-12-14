# Phase 14 slice 4: legal reports

## Built

- Police report: one row for each guest of a unit that stayed in the range, or the booker when the unit has no attached guest. Every nationality. Country names, gender, date of birth, the address, the phone, the arrival and departure and the status.
- Non-national guests: one row for each unit whose nationality is set and is not the property's country, with its tourism tax in the range and who collected a waived tax.
- Tourism tax by unit: one row per unit with tourism tax, reconciling with the Non-national guests report because both read the same attribution.
- Identity documents: the latest document of each guest, a Passport before any other type, shown as `Passport · A1234567`; the number is masked (`•••• 4567`) for a user without `guests.view-documents`.
- The three legal reports need `guests.view-documents` on top of `reports.view`; the shared middleware answers 403 otherwise, on the page, the PDF, the spreadsheet and the layout preview.
- Every export is logged. An export that carries a full identity number writes `report.exported_identity_numbers` with the report, dates, row count and format, never a number. A spreadsheet cell starting with `=`, `+`, `-`, `@`, tab or carriage return is exported as literal text, also in the legal exports.

## Ported from estatell

| estatell file                                                                                                                      | Roommah file                      | Change                                                                            |
| ---------------------------------------------------------------------------------------------------------------------------------- | --------------------------------- | --------------------------------------------------------------------------------- |
| `Services/Reports/PoliceReport.php`, `NonNationalGuestsReport.php`, `StayUnits.php`, `GuestIdentities.php`, `TourismTaxByUnit.php` | same names                        | `GuestIdentities` takes the "full numbers" decision once; the report passes it in |
| `Data/Reports/PoliceReportRow.php`, `NonNationalGuestRow.php`                                                                      | `Data/Reports/ArrayReportRow.php` | One row built from cells and values                                               |
| `Actions/Reports/LogIdentityExport.php`                                                                                            | same name                         | Entry property `property_id` is set; no document contents                         |
| `Http/Middleware/EnsureReportIsAvailable.php`                                                                                      | same name                         | Adds the document-permission refusal (403)                                        |
| `Services/Reservations/UnitNationality.php`                                                                                        | same name (already built)         | Reused: primary guest, else booker                                                |

## Left out

- estatell's per-user masking inside the row builder is kept, but Roommah refuses the report to a user without the document permission instead of showing a masked register to them. The mask still applies when a user has the report permission but not the document permission on a different route; the middleware makes that combination unreachable for these three reports.
- estatell's `foreign=1` filter on the Police report: the Non-national guests report covers that list.
- The `id_type` / `id_number` split columns are present but hidden by default, as in estatell.
- Boat, transfer and meal columns wait for phase 23.

## Fixed while porting

| ID  | Problem                                                                                             | Fix                                                                       | Test                           |
| --- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- | ------------------------------ |
| new | A report service read the signed-in user through the container, which the architecture test forbids | The report receives the request by constructor injection                  | `LegalReportsTest`             |
| new | estatell's Police report returned the booker's identity under the unit's guests                     | One row for the booker only when the unit has no attached guest           | `LegalReportsTest`             |
| new | The tourism tax report could show a unit with no tax                                                | A unit with a `0.00` tax is left out                                      | `LegalReportsTest` footnote    |
| new | The identity export log could carry the number in its message                                       | The message is fixed text; only report, dates, rows and format are logged | `LegalReportsTest` export test |

## Behavior changes

- The legal reports are closed to a user without `guests.view-documents`, where estatell showed a masked register. This is deliberate: a police register with masked numbers is still a register of personal data.
- The tourism tax report lists only units with a non-zero amount for the dates; a reversal removes the unit when it nets to zero.

## Frontend contract

| Method and URL                                  | Route name     | Page component | Props (Data class)        | Permission                               |
| ----------------------------------------------- | -------------- | -------------- | ------------------------- | ---------------------------------------- |
| `GET /p/{property}/reports/police-report`       | `reports.show` | `reports/show` | `ReportPageData`          | `reports.view` + `guests.view-documents` |
| `GET /p/{property}/reports/non-national-guests` | `reports.show` | `reports/show` | `ReportPageData` (`note`) | `reports.view` + `guests.view-documents` |
| `GET /p/{property}/reports/tourism-tax-by-unit` | `reports.show` | `reports/show` | `ReportPageData`          | `reports.view` + `guests.view-documents` |

Exports and layout preview use the shared `{report}` routes and the same permission.

| Form route                  | Fields and rules       | On success            | On refusal                                            |
| --------------------------- | ---------------------- | --------------------- | ----------------------------------------------------- |
| legal report page / exports | `from`, `to` (31 days) | Rows, totals and note | 403 without the document permission; 422 on the dates |

## Results

- `vendor/bin/pint --dirty --format agent`: passed.
- `vendor/bin/phpstan analyse --memory-limit=1G`: passed, 0 errors (see Open).
- `php artisan test --compact`: 1,095 tests, 9,495 assertions, all passed.
- `composer audit`: no advisories.

## Open

- The `id_type` and `id_number` columns repeat the identity column; a layout may hide either.
- The owner builds `reports/show`.
- Another agent was editing `app/Models/Property/Property.php` (a channel relation) in the same working tree during this slice; that file is not part of this slice.
