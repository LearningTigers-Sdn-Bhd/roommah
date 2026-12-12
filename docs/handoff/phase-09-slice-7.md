# Phase 09, Slice 7 — Arrival import

## Summary

Built the backend arrival CSV import workflow: template download, upload & preview, row-level matching and validation, reference grouping, live Roommah availability checks, deferred/out-of-scope dependency surfacing, and atomic confirmation through `CreateBooking`.

## Routes, permissions, and contracts

All routes are scoped under `p/{property:code}/reservations` with `auth`, `property.access`, and `can:reservations.manage`. Confirmation delegates to `CreateBooking`, which also enforces `reservations.change-price` on the acting user for imported stay totals.

| Method | URI                                               | Name                           | Permission                                                      | Purpose                                                                                                                                    |
| ------ | ------------------------------------------------- | ------------------------------ | --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| `GET`  | `/p/{property:code}/reservations/import`          | `reservations.import`          | `reservations.manage`                                           | Import page props / JSON (`supported_formats`, `max_rows`, `template_url`, `can_change_price`)                                             |
| `POST` | `/p/{property:code}/reservations/import/preview`  | `reservations.import.preview`  | `reservations.manage`                                           | Upload CSV (`file`, max 2048 KB) and return `{ preview }` with row-level outcomes, problems, groups, and recorded dependencies             |
| `POST` | `/p/{property:code}/reservations/import`          | `reservations.import.store`    | `reservations.manage` (+ `reservations.change-price` in Action) | Revalidate under property lock and import atomically; returns 201 (`created_count > 0`) or 200 (idempotent retry with `created_count = 0`) |
| `GET`  | `/p/{property:code}/reservations/import/template` | `reservations.import.template` | `reservations.manage`                                           | Download `arrival-import-template.csv` (SEC-04 formula-safe)                                                                               |

### Supported input formats

- `roommah_csv`: UTF-8 CSV (BOM stripped) requiring headers `res_no`, `guest`, `arrival`, `departure`, `total` and optional `room`, `room_type`, `adults`, `children`, `deposit`, `company`, `source`, `status`, `boat_in`, `boat_out`, `notes`.
- `ezee_csv`: eZee Arrival List CSV (`Res. No.`, `Guest`, `Room`, `Arrival`, `Departure`, `Pax`, `Total`, `Source`, `Status`, `Remarks`).
- Maximum 300 booking rows per file (`ArrivalImportReader::MAX_ROWS`).

### Refusal error codes (HTTP 422)

- Reader: `invalid_file`, `unsupported_format` (e.g. `.xlsx` — CSV only until `spatie/simple-excel` is installed in Phase 14), `missing_headers`, `empty_file`, `too_many_rows`.
- Action: `blocked_dependency`, `import_has_problems`, `nothing_to_import`, `booking_source_not_available`, plus any `CreateBooking` refusal (`price_override_not_allowed`, `rate_missing`, `not_available`, `room_not_free`, etc.) which rolls back the entire transaction.

## Key files added or updated

- [ArrivalImportOutcome.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Enums/Reservations/ArrivalImportOutcome.php)
- [ArrivalImportRowData.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Data/Reservations/ArrivalImportRowData.php), [ArrivalImportPreviewData.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Data/Reservations/ArrivalImportPreviewData.php), [ArrivalImportResultData.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Data/Reservations/ArrivalImportResultData.php)
- [ArrivalImportReader.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Services/Reservations/ArrivalImportReader.php)
- [ArrivalImportRowParser.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Services/Reservations/ArrivalImportRowParser.php)
- [ArrivalImportAvailabilityChecker.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Services/Reservations/ArrivalImportAvailabilityChecker.php)
- [ArrivalImportPlanner.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Services/Reservations/ArrivalImportPlanner.php)
- [ImportArrivals.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Actions/Reservations/ImportArrivals.php)
- [ArrivalImportRequest.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Http/Requests/Reservations/ArrivalImportRequest.php)
- [ArrivalImportController.php](file:///Users/sienz/coding/lt-tech-team/roommah/app/Http/Controllers/Reservations/ArrivalImportController.php)
- [reservations.php](file:///Users/sienz/coding/lt-tech-team/roommah/routes/staff/reservations.php)
- [ArrivalImportTest.php](file:///Users/sienz/coding/lt-tech-team/roommah/tests/Feature/Reservations/ArrivalImportTest.php)

## Behavior changes and deferred dependencies

Rows that depend on deferred phases or out-of-scope integrations are never silently dropped or reported as imported; they are marked `blocked_dependency`, recorded in `preview.dependencies` and `row.dependencies`, and block confirmation (`422 blocked_dependency`):

- `legacy_stay_ingestion` (Phase 11): rows arriving before the open business date or with `in_house` / `checked_in` / `checked_out` / `departed` / `completed` status.
- `deposit_posting` (Phase 10): rows with a non-zero `deposit`.
- `hold_creation` (Phase 16): rows with `hold` / `tentative` / `unconfirmed` status.
- `transportation_boats` (Phase 23): rows with `boat_in` or `boat_out` values.
- `out_of_scope_integration`: rows referencing cut-list integrations (`bukku`, `loyverse`, `wastays`, `qne`, `pos`).
- `.xlsx` spreadsheet uploads are deferred until `spatie/simple-excel` is added in Phase 14; CSV uploads (Roommah template and eZee CSV) are supported now.

## Verification

- `vendor/bin/pint --dirty --format agent` — passed.
- `vendor/bin/phpstan analyse --memory-limit=1G` — `[OK] No errors`.
- `php artisan test --compact --parallel` — `837 passed (6145 assertions)`.
- `composer audit` — `No security vulnerability advisories found.`

## Audit corrections

- Confirmation also requires `guests.manage` because the import creates guest profiles. Concurrent imports of the same property serialize without locking the property row. Room-type locks are taken in ID order across the file.
- eZee CSV accepts the original nightly rate, nights, deposit, source, and status headers. It reads room-first labels and timed dates and flags boat transport in remarks. Invalid dates, amounts, and occupant counts surface as row errors. All rows of a group must agree on company and booking source.
- Saved views in Phase 09 use the documented single-table default. Multiple selections in a single saved filter remain an owner decision.
