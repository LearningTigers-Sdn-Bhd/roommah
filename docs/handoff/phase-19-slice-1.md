# Phase 19 slice 1: Companies and contract rates

Commits: the shared foundation (`feat(city-ledger): add receivables schema and credit control core`) and `feat(city-ledger): manage companies and contracted rates`.

## Built

- Company directory per property: list with filters, page, add, edit, bulk add (up to 200 rows, all or nothing), suspend and reactivate, tax and billing details.
- Credit terms, direct billing, credit limit and payment schedule settings on the company.
- Rate plan access: everyone, all companies or selected companies, with desk and portal switches and a market.
- Company eligibility on booking creation and company change. A plan a company may not use is refused when the unit is added.

## Ported from estatell

Source paths are under `../estatell/estatell/app` at `352deaf75`.

| estatell file              | Roommah file                                        | Change                                                             |
| -------------------------- | --------------------------------------------------- | ------------------------------------------------------------------ |
| Company Actions            | `Actions/Companies/*`                               | Unique name is enforced by the index and answered as a field error |
| Rate plan company Actions  | `Actions/Rates/*`                                   | Access and company list save in one transaction                    |
| `UpdateReservationCompany` | `Actions/Reservations/UpdateReservationCompany.php` | Clearing the company follows the same refusals                     |
| Company rate access rules  | `Services/Rates/CompanyRateAccess.php`              | None                                                               |

## Left out

Old-system balances, accounting sync, onboarding company table, temporary passwords. Portal login email in the add and bulk forms is delivered with the portal slice.

## Fixed while porting

| ID or new | Problem                                                      | Fix                                                | Test                           |
| --------- | ------------------------------------------------------------ | -------------------------------------------------- | ------------------------------ |
| new       | A company (contract) rate could be offered online            | `offerableOnline()` keeps everyone-plans only      | `CompanySafetyTest`            |
| new       | The staff quote priced a company rate without a company      | Quote refuses unless the picked company may use it | `CompanySafetyTest`            |
| new       | Clearing a company skipped the plan and money checks         | Same checks as a change                            | `CompanySafetyTest`            |
| new       | A list filter sent as an array answered 500                  | `ListFilterRequest`                                | `CompanySafetyTest`            |
| new       | A company suspended during booking creation was still booked | Status rechecked under the company lock            | No concurrency test (see Open) |

## Behavior changes

- Company rates no longer appear in the public booking engine.
- Clearing a reservation's company can now be refused (`company_plan_conflict`, `master_has_payments`, `master_has_ar_invoice`).
- A rate list may keep a company that was suspended after it was added. Only new links must be active.

## Frontend contract

| Method and URL (prefix `/p/{property}/finance/city-ledger`)  | Route name (`finance.city-ledger.`)  | Page component                  | Props                                                                  | Permission        |
| ------------------------------------------------------------ | ------------------------------------ | ------------------------------- | ---------------------------------------------------------------------- | ----------------- |
| GET `companies`                                              | `companies.index`                    | `city-ledger/companies/index`   | `CompanyRowData[]`, types, markets, filters, currency                  | `company.view`    |
| GET `companies/{company}`                                    | `companies.show`                     | `city-ledger/companies/show`    | `CompanyData`, `CompanyRateData[]`, exposure, types, markets, currency | `company.view`    |
| GET `companies/bulk/new`                                     | `companies.bulk.create`              | `city-ledger/companies/bulk`    | types, markets                                                         | `company.manage`  |
| GET `/p/{property}/settings/rate-plans/{ratePlan}/companies` | `settings.rate-plans.companies.show` | `settings/rate-plans/companies` | plan, access, switches, market, listed and available companies         | `settings.manage` |

The staff booking form's `ratePlans` options now carry `company_access`, `company_at_desk`, `company_market` and `desk_company_ids`. `reservations.quote` accepts `company_id`.

| Form route                                       | Fields and rules                                                                                                                                                                                                                                                                                                                              | On success          | On refusal                               |
| ------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- | ---------------------------------------- |
| POST `companies`, PUT `companies/{company}`      | `name` (required, unique), `type`, `market`, `contact_email`, `contact_phone`, `direct_bill_enabled`, `credit_limit` (2 decimals, ≥ 0), `payment_terms_days` (0–3650), `pays_collected_taxes`, `payment_schedule_enabled`, `agent_deposit_percent`/`agent_deposit_hours`/`agent_full_payment_days` (all or none), `portal_cancel_cutoff_days` | Toast, company page | Field errors                             |
| POST `companies/bulk`                            | `rows[]`: the add fields, billing fields, `portal_cancel_cutoff_days`                                                                                                                                                                                                                                                                         | Toast, list         | `rows.{n}.{field}` errors; nothing saved |
| PUT `companies/{company}/billing`                | `brn`, `tin`, `sst_registration_number`, `billing_*`                                                                                                                                                                                                                                                                                          | Toast               | Toast when the company manages them      |
| POST `companies/{company}/suspend`, `reactivate` | none                                                                                                                                                                                                                                                                                                                                          | Toast               | Toast when already in that state         |
| PUT `settings.rate-plans.companies.update`       | `company_access`, `company_at_desk`, `company_in_portal`, `company_market`, `company_ids[]`                                                                                                                                                                                                                                                   | Toast               | Refusal message; nothing saved           |
| PUT `settings.rate-plans.companies.switch`       | `at_desk`, `in_portal`                                                                                                                                                                                                                                                                                                                        | Toast               | Refusal message                          |

Reservation create, add unit and company change accept `credit_override_reason`.

## Schema

Nine forward migrations `2026_12_14_12000{1..9}` (foundation commit). They add company payment-schedule columns, rate plan access columns, `company_rate_plans`, `ar_invoices`, `ar_payments`, `ar_allocations`, property agent terms and reservation deadlines, `company_users`, `payment_proofs`, `agent_payment_reminders`. Migration `120001` drops the unused `companies.portal_enabled`.

## Permissions

`company.view`, `company.manage`, `company.credit-override`, `city-ledger.invoice`, `city-ledger.credit-note`, `city-ledger.payment`, `city-ledger.allocate`, `payment-proof.review`. Role defaults are in `DefaultRoleEnum`.

## Shared files (expect overlap with other branches)

`bootstrap/app.php`, `bootstrap/providers.php`, `routes/web.php`, `routes/staff/rates.php`, `PermissionEnum`, `DefaultRoleEnum`, `User`, `Reservation`, `RatePlan`, reservation create, add-unit and company-change Actions, `CheckInGuards`, `FrontDeskServiceProvider` (the `CompanyCreditCheck` placeholder is replaced by `Services/Companies/Contracts/CreditLimitCheck`).

## Results

Run on an export of exactly the committed files, database `roommah_phase19_test`:

- PHPStan: passed, 0 errors.
- `tests/Feature/{CityLedger,Reservations,FrontDesk,Rates,BookingEngine}` and `tests/Arch`: 236 passed, 2350 assertions.
- Pint and `npm run check`: passed.

The full suite and `composer audit` run once at the end of the phase; see the slice 5 report.

## Open

- `AddRatePlanCompanies` has no route. It is used by tests only; the rate plan form uses `SyncRatePlanCompanies`. Keep or remove is the auditor's call.
- No two-connection test for suspension against booking creation.
