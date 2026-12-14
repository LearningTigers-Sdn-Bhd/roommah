# Phase 14 slice 3: financial reports

## Built

- Revenue by transaction code, live from the ledger for every date (day or month grouping), with lines, quantity sold and amount.
- Daily revenue: one row per date or month, one column for each revenue bucket and one for each tax of the property, so the columns add up to the ledger total.
- Daily charges: the charge register, Revenue at guest level, with the owner-line rule, base, discount, one column per tax and a hidden bucket, folio, code, status and staff column.
- Tax: one row per date and tax, with the percentage base (parent charge plus its inline discounts) and a blank base for a flat tax.
- Payments: one row per folio payment, with the receipt, method, staff, reference and notes; only Completed rows count in the total; a refund is negative.
- Folio ledger: every folio line of any kind by posting date, with a service date column, the guest or payer, the kind and the staff member.
- Outstanding balance and Deposit liability: the folios owing or in credit on one date, from the immutable ledger, with today's status and a note when the date is not the business date.
- Daily report tabs now link to the money reports, so the Daily report page and the money reports share their filters.
- `RevenueLedger`, `FolioBalancesOnDate`, `FolioReportRows`, `ChargeOwnerResolver`, `RevenueBucket` and `Money` as the shared readers and helpers.

## Ported from estatell

| estatell file                                                                                             | Roommah file                         | Change                                                                                                                                        |
| --------------------------------------------------------------------------------------------------------- | ------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------- |
| `Services/Reports/DailyRevenueQuery.php` (272 lines)                                                      | `Services/Reports/RevenueLedger.php` | One reader for every revenue figure: lines, buckets, booking counts, receipts and code revenue; the night audit keeps its own snapshot writer |
| `Services/Reports/RevenueReport.php`, `TaxReport.php`, `FolioLedgerReport.php`, `PaymentsReport.php`      | same names                           | Rows are `ArrayReportRow` maps, so a tax column can be added at read time                                                                     |
| `Services/Reports/DailyRevenueReport.php`, `DailyChargesReport.php`                                       | same names                           | Buckets in `RevenueBucket`; owner walk in `ChargeOwnerResolver`                                                                               |
| `Services/Reports/OutstandingBalanceReport.php`, `DepositLiabilityReport.php`                             | same names                           | `FolioReportRows` returns plain arrays instead of a data class per entry                                                                      |
| `Services/Reports/FolioBalancesOnDate.php`, `FolioReportRows.php`                                         | same names                           | Voided folios out, refunds and security deposits netted in one grouped query                                                                  |
| `Services/Reports/ReportFigures.php`                                                                      | `Services/Reports/Money.php`         | Same rounding, smaller surface                                                                                                                |
| `Data/Reports/RevenueRow.php`, `TaxRow`, `FolioLedgerRow`, `OutstandingBalanceRow`, `DepositLiabilityRow` | `Data/Reports/ArrayReportRow.php`    | One row class built from cells and values                                                                                                     |

## Left out

- City ledger payments (`ar_payments`): the City ledger module arrives in phase 19. Payments covers folio payments only.
- estatell's "Received on" date basis and the staff/refunds filters: they belong with the cash-up, which is not in this phase's scope. The columns are present so the owner can add them later without a layout migration.
- Meal counts and night audit history: meals arrive in phase 23 and the audit history is phase 13 work, already built there.
- The tax report's "Migrated from old system" table: Roommah has no migration import yet, so every line is live.

## Fixed while porting

| ID  | Problem                                                                                                    | Fix                                                                                                              | Test                                 |
| --- | ---------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ------------------------------------ |
| new | A CSV money cell was written as `200` or `-20.5`, so the file did not reconcile to the sen with the screen | CSV writes floats with two decimals; XLSX keeps a numeric cell                                                   | `MoneyReportsTest` export-total test |
| new | estatell's `PaymentsReport` summed `payments.amount`, which is always positive, so a refund added money    | The sign comes from `refund_of_id` and only Completed rows count                                                 | `MoneyReportsTest` payments test     |
| new | estatell's folio balance query counted a payment line with no payment row as neither paid nor refunded     | A payment line with no payment row counts as received; a refund is a payment row with `refund_of_id`             | `MoneyReportsTest` balance tests     |
| new | A tax line under a discount line counted its parent discount as the base                                   | The base is the parent charge plus the adjustment children of that parent, and a later discount is its own owner | `MoneyReportsTest` tax test          |
| new | Daily revenue's booking total was the sum of the rows, so a booking in two months counted twice            | The total row counts distinct reservations over the range                                                        | `DailyRevenueReport` totals          |
| new | Daily revenue could include a tax line whose code has no tax, inflating the total                          | Such a line is left out of every column and the total                                                            | `DailyRevenueReport` rows            |

## Behavior changes

- The Daily report tabs open the money reports with the same dates; the money reports are not tabs inside one page, so their own layouts and exports stay separate.
- Outstanding balance and Deposit liability show today's status with a note when the date is not the business date, as estatell did.

## Frontend contract

| Method and URL                                  | Route name             | Page component         | Props (Data class)                            | Permission     |
| ----------------------------------------------- | ---------------------- | ---------------------- | --------------------------------------------- | -------------- |
| `GET /p/{property}/reports/revenue`             | `reports.show`         | `reports/show`         | `ReportPageData` (`group`: day/month)         | `reports.view` |
| `GET /p/{property}/reports/daily-revenue`       | `reports.show`         | `reports/show`         | `ReportPageData` (one column per tax)         | `reports.view` |
| `GET /p/{property}/reports/daily-charges`       | `reports.show`         | `reports/show`         | `ReportPageData`                              | `reports.view` |
| `GET /p/{property}/reports/tax`                 | `reports.show`         | `reports/show`         | `ReportPageData`                              | `reports.view` |
| `GET /p/{property}/reports/payments`            | `reports.show`         | `reports/show`         | `ReportPageData`                              | `reports.view` |
| `GET /p/{property}/reports/folio-ledger`        | `reports.show`         | `reports/show`         | `ReportPageData`                              | `reports.view` |
| `GET /p/{property}/reports/outstanding-balance` | `reports.show`         | `reports/show`         | `ReportPageData` (`oneDate`, `note`)          | `reports.view` |
| `GET /p/{property}/reports/deposit-liability`   | `reports.show`         | `reports/show`         | `ReportPageData` (`oneDate`, `note`)          | `reports.view` |
| `GET /p/{property}/reports/daily-report`        | `reports.daily-report` | `reports/daily-report` | `overview`, `filters`, `tabs`, `businessDate` | `reports.view` |

| Form route                  | Fields and rules                                                                                                        | On success      | On refusal         |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------- | --------------- | ------------------ |
| money report page / exports | `from`, `to` (366 days; 31 for the Folio ledger and Daily charges), `group` (day/month for Revenue, Tax, Daily revenue) | Rows and totals | 422 on `to`/`from` |

## Results

- `vendor/bin/pint --dirty --format agent`: passed (formatting fixed).
- `vendor/bin/phpstan analyse --memory-limit=1G`: passed, 0 errors.
- `php artisan test --compact`: 1,085 tests, 9,462 assertions, all passed.
- `composer audit`: no advisories.

## Open

- City ledger payments are not in the Payments report until phase 19.
- The cash-up (by method and by staff) and the refunds filter are not ported; the columns exist for a later slice without a layout migration.
- The owner builds `reports/show` and the money report pages.
