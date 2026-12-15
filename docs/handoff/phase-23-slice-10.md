# Phase 23 slice 10 — Extras reports

## What changed

Added four Front Desk reports to the existing report registry. The page, PDF, spreadsheet and saved layout all use the same definition and feature check.

## Ported from estatell

The MealCountsReport, BoatManifestReport, TransferManifestReport and FacilityBookingsReport services at 352deaf75 map to the same names in Roommah. They reuse MealCounts, BoatBoard, TransferBoardRows and the property facility bookings and crew. The existing report framework handles pagination, sorting, totals and export.

## Left out

No frontend edits. Detailed passenger contact information stays on the existing permission-checked transport manifests. No POS or meal redemption data.

## Fixed while porting

ExtrasReportTest checks property isolation, report permission, disabled modules, individual transport modes, bounded query counts, unknown selected keys, cancelled bookings and exports. A cancelled facility booking remains visible and contributes zero to booked quantity. Slot occupancy includes tentative and confirmed quantities.

## Behavior changes

D-PKG-05 keeps the kitchen page at meal-counts. The registry version uses meal-summary. Registry manifests show operational data without passenger names or phone numbers. Facility rows display booked quantity against slot capacity instead of a separate section footer. D-EXTRAS-01 clarifies older decision numbers shared with unrelated work on main.

## Frontend contract

GET /p/{property:code}/reports/{report} (reports.show) renders reports/show. Requires reports.view. A disabled report returns 404. The common props include report, title, category, layout, columns, rows with key and cells, pagination, totals, filters, sort, oneDate, maxRangeDays, canEditLayout, canExport, currency and businessDate.

- meal-summary requires Meals. Date, meal, adults, children and total. Keys combine date and period ID.
- boat-manifest requires boat transport. Direction, time, route, boat, room, reservation, counts and boarding status. Keys combine direction, unit and leg.
- transfer-manifest requires road transport. Pickup, direction, route, place, part, vehicle, driver, room, reservation and counts. Keys are leg IDs.
- facility-bookings requires Facilities. Facility, time, status, reservation or event reference, room, tour, crew, boat, unit, quantity, capacity and booked count. Keys are booking IDs.

Manifests take date. Meals and facilities take inclusive from and to up to 31 days. Dates are YYYY-MM-DD and default to the business date. POST /pdf and /spreadsheet under each report use reports.pdf and reports.spreadsheet. Send the same filters, optional sort and up to 500 rowKeys. Spreadsheet format is csv or xlsx. Layout update, reset and preview use the existing reports.layout routes and settings.manage.

## Results

Pint dirty passed. PHPStan reported no errors. Composer audit found no advisories. Reports passed 98 tests with 583 assertions, including 7 extras tests with 110 assertions.

After the selling commit, git rebase --onto main 99c5e1f feat/hotel-extras completed without conflicts. Verified 909dcd4 is an ancestor and 99c5e1f is absent. The package migrations follow facilities and events with distinct timestamps.

Focused parallel runs on the replacement base passed 823 tests across 17 modules in db_roommah_extras_test. Packages 18, Catalogues 106, BusinessDates 5, Rates 58, Facilities 34, Events 34, Folio 38, Reservations 44, Payments 4, NightAudit 81, Channels 54, Meals 37, Transportation 64, CityLedger 75, FrontDesk 39, Staff 34 and Reports 98.

## Open

All ten slices await independent audit. The facility room column uses the first assigned room. The dedicated operational boards remain the source for passenger contacts and live assignments. No push or merge.
