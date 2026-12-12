# Phase 09 slice 2: Reservation list

Starting SHA: `e328040`

## Built

- Added `App\Support\SpreadsheetCell` (SEC-04) to neutralize spreadsheet formula injection (`=`, `+`, `-`, `@`, tab, CR, including after leading spaces).
- Created clean migrations, enums, models, and factories for `reservation_views` (simple single-table schema pending owner decision on estatell's 6 newer join tables) and `reservation_remarks` (`RemarkKind`).
- Split estatell's `ReservationDirectory` into focused services: `UnitRules`, `ReservationMoney`, `ReservationViews`, `ReservationListFilters`, `ReservationListQuery`, and `ReservationListCounts`.
- Calculated balances strictly from non-voided folios (`charged`, `paid` excluding `DIRECT_BILL`, `billed` for `DIRECT_BILL`, and `balance`), with `room_total` from inventory-holding units.
- Built `ReservationListController`, `ReservationExportController` (formula-safe CSV sharing the list query and rejecting all-dates / >366-day ranges), and `ReservationViewController` (property-scoped saved-view CRUD behind `settings.manage`).
- Added `ReservationListTest` covering permissions, property isolation, business-date relative views, paid-vs-billed ledger math, export parity, SEC-04 formula escaping, saved-view CRUD, and fixed query counts as rows grow.

## Ported from estatell

| estatell file                                                       | Roommah file                                                                                                                   | Change                                                                                                                                                      |
| ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Services/Reservations/ReservationDirectory.php` (828 lines)    | `ReservationListFilters`, `ReservationListQuery`, `ReservationListCounts`, `ReservationMoney`, `UnitRules`, `ReservationViews` | Split into 6 focused classes; replaced `spatie/laravel-query-builder` with `when()` + allowlisted sort fallback; used `SearchPattern::contains()` (SEC-15). |
| `app/Http/Controllers/Reservations/ReservationExportController.php` | `ReservationExportController`, `ReservationCsvExporter`                                                                        | Streamed CSV with `SpreadsheetCell::safe()` (SEC-04); PDF export joins via shared PDF factory in Slice 6.                                                   |
| `app/Actions/Reservations/*ReservationView*.php`                    | `SaveReservationView`                                                                                                          | Simplified single-table CRUD pending owner decision on the 6 newer multi-value join tables.                                                                 |

## Left out

- estatell's 6 newer saved-view join tables (`reservation_view_statuses`, `reservation_view_remark_kinds`, `reservation_view_booking_sources`, `reservation_view_companies`, `reservation_view_sales_people`, `reservation_view_market_segments`, `reservation_view_columns`) — held pending owner decision (recorded in `docs/decisions.md`).
- Group-by-room / meal-time grouping and multi-property group mode (deferred to Group mode / Reports phases).
- PDF list export (wired to shared Dompdf factory in Slice 6).

## Fixed while porting

| ID or new | Problem                                                                       | Fix                                                                             | Test                                                 |
| --------- | ----------------------------------------------------------------------------- | ------------------------------------------------------------------------------- | ---------------------------------------------------- |
| SEC-04    | Exports did not neutralize spreadsheet formulas (`=`, `+`, `-`, `@`, tab, CR) | Created `App\Support\SpreadsheetCell::safe()` and applied to all CSV text cells | `tests/Feature/Reservations/ReservationListTest.php` |
| SEC-15    | Search queries must escape `%` and `_` wildcards                              | Used `SearchPattern::contains()` in `ReservationListQuery`                      | `tests/Feature/Reservations/ReservationListTest.php` |

## Behavior changes

- Saved views currently use a single `reservation_views` table with scalar filter columns instead of 6 multi-value join tables while the owner's decision is pending.

## Frontend contract

| Method and URL                                                   | Route name                   | Page component       | Props (Data class)        | Permission          |
| ---------------------------------------------------------------- | ---------------------------- | -------------------- | ------------------------- | ------------------- |
| `GET /p/{property:code}/reservations`                            | `reservations.index`         | `reservations/index` | `ReservationListPageData` | `reservations.view` |
| `GET /p/{property:code}/reservations/export`                     | `reservations.export`        | CSV stream           | —                         | `reservations.view` |
| `POST /p/{property:code}/reservations/views`                     | `reservations.views.store`   | Redirect             | —                         | `settings.manage`   |
| `PUT /p/{property:code}/reservations/views/{reservationView}`    | `reservations.views.update`  | Redirect             | —                         | `settings.manage`   |
| `DELETE /p/{property:code}/reservations/views/{reservationView}` | `reservations.views.destroy` | Redirect             | —                         | `settings.manage`   |

| Form route                                       | Fields and rules                                                                                                                                                                                                                                                                                               | On success                       | On refusal                      |
| ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------- | ------------------------------- |
| `POST/PUT /p/{property:code}/reservations/views` | `name` (required, unique per property), `icon`, `position`, `is_hidden`, `rule` (`ReservationViewRule`), `date_offset_days` (-365..365), `date_span_days` (1..366), `shows_everyone`, `sort` (allowlisted), `status`, `booking_source_id`, `company_id`, `sales_person_id`, `market_segment_id`, `remark_kind` | Redirect to `reservations.index` | Redirect back with field errors |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    817 passed (5875 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- **Owner decision needed:** Is the simpler single-table `reservation_views` schema (scalar filter columns) enough, or should we port estatell's 6 newer multi-value filter/column join tables? Recorded in `docs/decisions.md`.

## Audit corrections

- CSV and PDF exports require both date boundaries. They return a refusal if the selection exceeds 5,000 rows, so a partial file cannot be mistaken for a complete export.
