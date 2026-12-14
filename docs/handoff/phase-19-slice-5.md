# Phase 19 slice 5: Company portal

## Built

- Invitation by email: single use, 72 hours, accept or decline.
- Portal: quote, book on credit, view, free cancel or cancellation request, confirmation PDF, payment schedule, statements, invoices, receipts, payment slip upload.
- Staff: set the portal login (also on company add and bulk add), review slips, answer cancellation requests.

## Ported from estatell

| estatell file                                   | Roommah file                        | Change                                          |
| ----------------------------------------------- | ----------------------------------- | ----------------------------------------------- |
| `Actions/Portal/*`, `Services/Portal/*`         | `Actions/Portal`, `Services/Portal` | Invitations instead of temporary passwords      |
| `StaffInvitation` flow (Roommah)                | `PortalInvitationController`        | Token hashed, single use                        |
| `Actions/Payments/AcceptPaymentProof`, `Reject` | `Actions/CityLedger/*`              | Posts to the account or the company folio, once |

## Left out

"How to pay" page, portal guest-name editing, staff notification of new requests or slips.

## Fixed while porting

| ID or new | Problem                                                             | Fix                                              | Test                |
| --------- | ------------------------------------------------------------------- | ------------------------------------------------ | ------------------- |
| new       | The raw token was never sent and accept and decline had no routes   | Token in an encrypted notification, three routes | `PortalAccessTest`  |
| new       | Portal cancel skipped inventory, night, channel cleanup and logging | Uses `CancelUnits`                               | `PortalBookingTest` |
| new       | Two beds made four units, and guests were not attached              | One line per type, one guest per unit            | `PortalBookingTest` |
| new       | Another company's booking or invoice id became an account slip      | 404                                              | `PaymentProofTest`  |
| new       | A slip could target a closed booking or invoice                     | Refused                                          | `PaymentProofTest`  |
| new       | A slip could be recorded with any payment method                    | Bank transfer only                               | `PaymentProofTest`  |
| new       | Amount compared as a float                                          | `BigDecimal`                                     | None                |
| new       | Portal paid figure included other payers' folios                    | Only the company's folios                        | None                |

## Behavior changes

- A company user signing in through two-factor now lands on the portal.
- A company can ask again after staff answered an earlier cancellation request.
- A login that accepted an invitation before must be signed in to accept another one. The token never changes its password.

## Frontend contract

| Method and URL (prefix `/portal`)                                         | Route name (`portal.`)               | Page component                                 | Props                                                                           |
| ------------------------------------------------------------------------- | ------------------------------------ | ---------------------------------------------- | ------------------------------------------------------------------------------- |
| GET `/`, `properties`                                                     | `dashboard`, `properties`            | `portal/dashboard`, `portal/properties`        | invitations, properties                                                         |
| GET `invitations/{token}` (no sign-in)                                    | `invitations.show`                   | `portal/invitations/show` or `.../unavailable` | token, email, companyName, propertyName, needsPassword, signedIn                |
| GET `{property}/bookings`, `bookings/new`, `bookings/{id}`                | `bookings.index`, `.create`, `.show` | `portal/bookings/index`, `create`, `show`      | company, bookings or ratePlans or booking + `paymentSchedule`                   |
| GET `{property}/statements`                                               | `statements`                         | `portal/statements`                            | company, statement, summary, invoices, payments, proofs, canSendProof, currency |
| GET `.../confirmation.pdf`, `statements.pdf`, invoice, receipt, slip file | `bookings.confirmation` and others   | file                                           | none                                                                            |

All portal routes need a company login with an active link at a live property. Another company's record answers 404.

| Form route                                    | Fields and rules                                                                                          | On success       | On refusal                   |
| --------------------------------------------- | --------------------------------------------------------------------------------------------------------- | ---------------- | ---------------------------- |
| POST `{property}/bookings/quote` (JSON)       | `arrival_date`, `departure_date`, `lines[]{room_type_id, rate_plan_id, adults, beds, child_ages}`         | `{total, lines}` | 422 `{refusal}`              |
| POST `{property}/bookings`                    | quote fields, `expected_total`, `external_reference`, `lines.*.guests[]` (one per bed)                    | booking page     | `errors.booking`             |
| POST `.../cancel`, `.../request-cancellation` | none                                                                                                      | Toast            | `errors.booking`             |
| POST `{property}/payment-proofs`              | `file` (image or PDF, 10 MB), `amount`, `reference`, `bank_account_id`, `ar_invoice_id`, `reservation_id` | Toast            | `errors.file`, 404           |
| POST `invitations/{token}/accept`             | `password` + confirmation when `needsPassword`                                                            | portal dashboard | `errors.invitation` or login |
| POST `invitations/{token}/decline`            | none                                                                                                      | invitation page  | `errors.invitation`          |

| Staff (prefix `/p/{property}/finance/city-ledger`)                | Page or fields                                                                                          | Permission                             |
| ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- | -------------------------------------- |
| PUT `companies/{company}/portal`                                  | `portal_email`, `portal_cancel_cutoff_days`                                                             | `company.manage`                       |
| POST `companies`, `companies/bulk`                                | new optional `portal_email` per company                                                                 | `company.manage`                       |
| GET `cancellation-requests`                                       | `city-ledger/cancellation-requests`, `rows[]{reservation_id, reference, company, status, requested_at}` | `company.view`                         |
| POST `cancellation-requests/{reservation}/resolve`                | marks answered; staff cancel units themselves                                                           | `reservations.manage`                  |
| GET `proofs/{proof}/file`, POST `proofs/{proof}/accept`, `reject` | `payment_method_id` optional (bank transfer), `reason`                                                  | `company.view`, `payment-proof.review` |

## Schema

Foundation commit only. No new migration.

## Executor results before audit

The executor reported the following on 2026-12-14.

- `composer ci:check`: passed. `npm run check`, `types:check` (after `php artisan wayfinder:generate --with-form`), Pint, PHPStan 0 errors, full suite 1326 passed, 11329 assertions.
- `composer validate --no-check-publish`, `tests/Arch`, `composer audit`: passed.
- Migrations on a fresh PostgreSQL database: upgrade from `b0a6fa0`, rollback of the 9 phase migrations and reapply passed. Rollback differs from the base schema only in the position of `companies.portal_enabled`. Not tested with existing rows.

## Audit of all five slices

Local PASS after corrections. The branch was rebased from `b0a6fa0` onto `8cab04e`. References below use the original `98ff88d` line numbers.

### Findings and behavior changes

- `2026_12_14_120001_add_city_ledger_columns_to_companies_table.php:30` dropped the legacy portal flag. Both values came back false after rollback. The migration now preserves both settings and syncs permissions for existing default roles. An accepted invitation is still required.
- `VoidArInvoice.php:55` changed issued records in place. Migration `120010` adds dated `ar_reversals` and read views for current status. PostgreSQL rejects updates and deletes on originals and reversals. Allocations, voids and reversals require an open business date. Voided invoices show the original amount and zero due. See `ArLedgerTest` and `ArPaymentTest`.
- `AgingReport.php:73` used current balances for past dates. After a later payment the statement still showed RM 400 and aging showed zero. Staff statements, aging and the portal summary now use the selected business date, including dated reversals. This differs from the current-balance approach in estatell. In the regression test, the amount due is RM 400 on October 13, zero on payment day and RM 400 again on reversal day.
- `StatementRangeRequest.php:35` started a September 20 statement on October 1. Omitting `from` now uses the first day of the selected month. Inverted ranges return a `from` error. Statement lines can have `kind = reversal`. Receipts use the posting business date for accounting and retain the date received.
- `AcceptPaymentProof.php:163` left the named RM 500 invoice unpaid when an older one existed. An RM 200 slip now leaves RM 300 on the named invoice and RM 500 on the older one. Only surplus goes to the oldest due invoice, following estatell. See `PaymentProofTest`.
- `AgentPaymentsDue.php:40` issued 36 queries for one booking and 57 for two. `PaymentScheduleTest` now verifies identical counts with two different amounts due. Reminders and credit checks also use batched booking data.
- `CancelPortalReservation.php:48` could act on a reassigned stay. `CompanyPortalLoginController.php:36` saved the cutoff even if the email was refused. Ownership is rechecked under lock and the cutoff changes only on success. Concurrent invitations can set a first password only once. See `PortalBookingTest` and `PortalAccessTest`.
- Invalid IDs now return 404. Invalid payment methods and amounts outside decimal precision return field errors. Rate switches require both `at_desk` and `in_portal` booleans. Tests now exercise the production rate sync and switch actions. Removed `AddRatePlanCompanies` and the three unused fallback services.

### Audit checks

- Upgraded a separate PostgreSQL test database from `8cab04e` with two synthetic companies and five existing default roles. Rolled back all ten migrations and reapplied. Both portal flags and the 30-day and zero-day terms survived. No company links were created. Owners and Managers received eight permissions each, Finance seven, Front Desk one and Housekeeping zero. Only Owners and Managers received the credit override by default.
- Parallel feature tests and architecture checks passed. 552 tests passed with 4,653 assertions across CityLedger (75), Portal (33), Reservations (44), Folio (38), FrontDesk (39), Rates (58), BookingEngine (71), Arch (9), Staff (34), Auth (25), Payments (4), BusinessDates (5), NightAudit (81) and SelfCheckIn (36).
- `vendor/bin/pint --dirty --format agent`, `composer lint:check`, `npm run check`, `npm run types:check` and Composer validation passed. PHPStan returned `[OK] No errors`. Composer audit returned `No security vulnerability advisories found.`
- No frontend changes. The full run above was the executor's pre-audit result. Local verification covered affected suites only. Nothing was pushed and GitHub CI was not run.

### Remaining checks

- No production data or large-property load test. The due list, receipts and statement still load their full result sets. The upgrade tested the main schema, not a database already running the unpublished draft migrations.
- No separate race test for suspension during booking creation. The booking action rechecks company status under lock.
- Pending invitations are visible on the dashboard. Accept or decline through the emailed link.
