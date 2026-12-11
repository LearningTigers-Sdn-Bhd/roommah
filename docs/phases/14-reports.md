# Phase 14: Reports

Numbers the owner and the law need.

## Read

- estatell `docs/22-reports/01` to `06`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Services/Reports`, `Actions/Reports`, `Data/Reports`
- `Http/Controllers/Reports`, `Http/Middleware/EnsureReportIsAvailable`

## Tables

`report_layouts`, `report_layout_columns`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                 | Build                                                                              |
| --- | --------------------- | ---------------------------------------------------------------------------------- |
| 1   | Report frame          | Registry, filters, permission per report, layouts, PDF, CSV and Excel, export log. |
| 2   | Daily and guest lists | Arrivals, departures, in-house, checked-out, house status, daily report.           |
| 3   | Money                 | Revenue, tax, payments, outstanding, deposits, daily charges.                      |
| 4   | Legal                 | Police report, non-national guests, tourism tax by unit.                           |
| 5   | Performance           | Occupancy, forecast, rooms on books, booking changes, charts data.                 |

## Watch out

- `Enums/ReportKey.php` is 1,191 lines. Build a definition class per report.
- Skip boat, meal, transfer, facility and agent reports until their phase.
- Stream big exports. Do not load every row.
- Legal reports contain identity numbers: extra permission, and log every export without the numbers.
- Delete temporary files even when sending fails.

## Must be tested

- A cell starting with `=` is exported as text
- Totals equal the ledger for the same dates
- Another property's data never appears

## Done when

Daily, money and legal reports match the ledger. SEC-04 is closed.
