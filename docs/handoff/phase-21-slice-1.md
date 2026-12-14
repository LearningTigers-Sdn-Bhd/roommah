# Phase 21 slice 1: commissions and payouts

## Built

- Commission rates with history. Admins add a rate from a date. Past rates never change.
- Charging periods per property and service. Admins start, stop and cancel them.
- Commission ledger (`commission_entries`). Idempotent posting. Reversals only. A database trigger blocks update and delete.
- Money entries for booking engine payments and refunds (`RecordBookingEngineMoney`).
- Commission for booking engine and channel manager stays (`RecordReservationCommission`, `ChannelManagerCommission`), run hourly by `RecordDueCommissions`.
- Draft vouchers on the 16th, one per property and cycle (`GenerateDraftVouchers`). MYR carry-forward under RM 50, at most two cycles in a row. Every other currency is a draft.
- Voucher adjustments on drafts, with a reason. A repeated key applies once.
- Approve and mark paid. Both lock the voucher row.
- Admin Bookings tab and Vouchers tab, with totals by currency.
- Property Payouts page: summary, bookings, visible vouchers, and one voucher. Drafts never show.
- `payouts.view` permission. The Owner role has it by default.

## Ported from estatell

| estatell file                             | Roommah file                                                  | Change                                                     |
| ----------------------------------------- | ------------------------------------------------------------- | ---------------------------------------------------------- |
| `docs/30-commission-fees/*` (read only)   | `docs/decisions.md` D-033, D-034                              | Read for the rules.                                        |
| `Actions/Commissions/*`                   | `app/Actions/Commissions/*`                                   | Rebuilt. Money is `decimal(12,2)`. Row locks added.        |
| `Services/Commissions/PayoutCycle`        | `app/Services/Commissions/PayoutCycle.php`                    | Same cycle rules. Unit tested.                             |
| `Services/Commissions/CommissionTotals`   | `app/Services/Commissions/CommissionTotals.php`               | Hard-coded `MYR` removed. Totals group by currency.        |
| `Services/Commissions/CommissionBookings` | `app/Services/Commissions/CommissionBookings.php`             | Search uses `SearchPattern` (SEC-15).                      |
| `Services/Commissions/PropertyPayouts`    | `app/Services/Commissions/PropertyPayouts.php`                | New. Drafts hidden. Bank account not sent to the property. |
| `Models/Commissions/*`                    | `app/Models/Commissions/*`                                    | Clean models with casts.                                   |
| `database/migrations` (commission tables) | `database/migrations/2026_12_14_1147*`, `2026_12_15_010501_*` | One create per table. CHECK and unique constraints kept.   |

## Left out

- Voucher PDF. Not in the slice list. Add it with the owner's PDF rules.
- Curlec Route payouts. Estatell's docs say this waits for Curlec's answers.
- SST and e-invoice on commission. Parked by the owner.
- Sidebar links and pages. Backend only.

## Fixed while porting

| ID or new | Problem                                                                                                           | Fix                                                            | Test                                                                                          |
| --------- | ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| new       | `CancelCommissionPeriod::hasEntries` passed a query builder as a column name. It would throw at runtime.          | Rewritten as a subquery of reservation departures.             | `CommissionSettingsTest`, "keeps a future period that already contributed a commission entry" |
| new       | `CommissionSettings::periods` read the current rate from a `DISTINCT` query, so the result depended on row order. | Reads the newest rate in force per service, explicitly.        | `CommissionSettingsTest`, rate history and status                                             |
| new       | Some WIP files had lost their namespace backslashes. PHP still parsed them, but the names were wrong.             | Restored.                                                      | All commission tests                                                                          |
| new       | `CommissionTotals::heldOutsideLedger` built raw SQL by concatenation.                                             | Refunds are a grouped subquery joined on property and payment. | Runs in the admin Bookings test. No refund case yet (see Open)                                |
| SEC-15    | `ilike` search with raw `%` and `_`.                                                                              | `SearchPattern::contains`.                                     | Covered by the shared helper's existing tests                                                 |

## Behavior changes

- Curlec online payment is only for MYR properties. Other properties get a refusal that says so and tells the guest to pay at the property. Booking engine and self check-in both apply this (D-032).
- Commission entries and vouchers use the property's currency. Totals never add currencies together.
- Admin commission pages return 404 to non-admins and redirect admins without two-factor (D-034).

## Frontend contract

For the owner, who builds the pages.

| Method and URL                                                                      | Route name                                     | Page component                     | Props                                                                                                    | Permission                 |
| ----------------------------------------------------------------------------------- | ---------------------------------------------- | ---------------------------------- | -------------------------------------------------------------------------------------------------------- | -------------------------- |
| GET `/admin/commissions`                                                            | `admin.commissions.index`                      | `admin/commissions/index`          | `bookings` (paginated rows), `bookingTotals` (by currency), `cards` (CommissionTotalsData), `properties` | Platform admin, two-factor |
| GET `/admin/commissions/vouchers`                                                   | `admin.commissions.vouchers.index`             | `admin/commissions/vouchers/index` | `vouchers`, `totals`                                                                                     | Platform admin, two-factor |
| GET `/admin/commissions/vouchers/{voucher}`                                         | `admin.commissions.vouchers.show`              | `admin/commissions/vouchers/show`  | `voucher`, `lines` (bank account included for admins)                                                    | Platform admin, two-factor |
| PUT `/admin/commissions/vouchers/{voucher}/approve`                                 | `admin.commissions.vouchers.approve`           | none (redirect)                    | none                                                                                                     | Platform admin, two-factor |
| PUT `/admin/commissions/vouchers/{voucher}/paid`                                    | `admin.commissions.vouchers.paid`              | none (redirect)                    | none                                                                                                     | Platform admin, two-factor |
| POST `/admin/commissions/vouchers/{voucher}/adjustments`                            | `admin.commissions.vouchers.adjustments.store` | none (redirect)                    | none                                                                                                     | Platform admin, two-factor |
| GET `/admin/settings/commissions`                                                   | `admin.settings.commissions`                   | `admin/settings/commissions`       | `commissionRates`                                                                                        | Platform admin, two-factor |
| POST `/admin/settings/commissions/rates`                                            | `admin.settings.commissions.rates.store`       | none (redirect)                    | none                                                                                                     | Platform admin, two-factor |
| GET `/admin/properties/{property:code}/commissions`                                 | `admin.properties.commissions`                 | `admin/properties/commissions`     | `commissionServices`, `commissionHistory`, `property`                                                    | Platform admin, two-factor |
| POST `/admin/properties/{property:code}/commissions/periods`                        | `admin.properties.commissions.start`           | none (redirect)                    | none                                                                                                     | Platform admin, two-factor |
| PUT `/admin/properties/{property:code}/commissions/periods/{commissionPeriod}/stop` | `admin.properties.commissions.stop`            | none (redirect)                    | none                                                                                                     | Platform admin, two-factor |
| DELETE `/admin/properties/{property:code}/commissions/periods/{commissionPeriod}`   | `admin.properties.commissions.cancel`          | none (redirect)                    | none                                                                                                     | Platform admin, two-factor |
| GET `/p/{property:code}/finance/payouts`                                            | `finance.payouts.index`                        | `finance/payouts/index`            | `summary`, `bookings`, `totals`, `property`                                                              | `payouts.view`             |
| GET `/p/{property:code}/finance/payouts/vouchers`                                   | `finance.payouts.vouchers`                     | `finance/payouts/vouchers`         | `vouchers`, `currency`, `property`                                                                       | `payouts.view`             |
| GET `/p/{property:code}/finance/payouts/vouchers/{payoutVoucher}`                   | `finance.payouts.vouchers.show`                | `finance/payouts/voucher`          | `voucher` (totals only), `currency`, `property`                                                          | `payouts.view`             |

| Form route                                     | Fields and rules                                                                           | On success          | On refusal                                     |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------ | ------------------- | ---------------------------------------------- |
| `admin.settings.commissions.rates.store`       | `service` (enum), `rate` (0 to 100, 2 decimals), `effective_from` (date, not before today) | Redirect with toast | 422 with field errors, or a refusal            |
| `admin.properties.commissions.start`           | `service`, `starts_on` (today or later, Malaysia time)                                     | Redirect with toast | 422 on overlap or an open period               |
| `admin.properties.commissions.stop`            | `ends_on` (today or later, not before start)                                               | Redirect with toast | 422 when the period is not open                |
| `admin.properties.commissions.cancel`          | none                                                                                       | Redirect with toast | 422 when the period has started or has entries |
| `admin.commissions.vouchers.paid`              | `paid_on` (not in the future), `paid_reference` (required)                                 | Redirect            | 422 when not approved                          |
| `admin.commissions.vouchers.adjustments.store` | `amount` (signed), `reason` (required), `idempotency_key`                                  | Redirect            | 422 when the voucher is not a draft            |

## Results

Run from the worktree on branch `feat/finance-compliance`. Tests used the local database `roommah_finance_test` through a local config copy with a test APP_KEY. That copy is not committed.

```text
vendor/bin/pint --format agent                  {"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G    {"tool":"phpstan","result":"passed","errors":0}
php artisan test tests/Feature/Commissions tests/Unit/Commissions tests/Feature/BookingEngine/CurlecPaymentTest.php tests/Feature/SelfCheckIn/StaySettlementTest.php tests/Arch
                                                69 passed, 0 failed
php artisan test --parallel tests/Feature/BookingEngine   72 passed
php artisan test --parallel tests/Feature/SelfCheckIn     37 passed
composer lint:check                              {"tool":"pint","result":"passed"}
npm run check                                    All 223 files formatted. No warnings or lint errors in 65 files.
composer audit                                   No security vulnerability advisories found.
```

## Open

- **Not verified:** the hourly `RecordDueCommissions` run has no end-to-end test. The recording action is tested directly, and a repeat run writes nothing new.
- **Not verified:** the concurrent approve test ran on separate connections and passed. Paying the same voucher from two requests is tested sequentially only.
- **Voucher PDF** is not built. Owner to decide.
- **Admin sidebar and pages** are for the owner to build.
- **Held-money total** (`heldOutsideLedger`) has no refund case in a test. Only the query running is covered.
- **Curlec money entries** use the booking hold's room total as the cap. This matches estatell's rule. Not tested against a live Curlec payment.
