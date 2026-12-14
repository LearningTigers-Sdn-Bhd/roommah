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

| Method and URL (prefix `/portal`)                                         | Route name (`portal.`)               | Page component                                 | Props                                                            |
| ------------------------------------------------------------------------- | ------------------------------------ | ---------------------------------------------- | ---------------------------------------------------------------- |
| GET `/`, `properties`                                                     | `dashboard`, `properties`            | `portal/dashboard`, `portal/properties`        | invitations, properties                                          |
| GET `invitations/{token}` (no sign-in)                                    | `invitations.show`                   | `portal/invitations/show` or `.../unavailable` | token, email, companyName, propertyName, needsPassword, signedIn |
| GET `{property}/bookings`, `bookings/new`, `bookings/{id}`                | `bookings.index`, `.create`, `.show` | `portal/bookings/index`, `create`, `show`      | company, bookings or ratePlans or booking + `paymentSchedule`    |
| GET `{property}/statements`                                               | `statements`                         | per `PortalStatementController`                | invoices, payments, slips, summary                               |
| GET `.../confirmation.pdf`, `statements.pdf`, invoice, receipt, slip file | `bookings.confirmation` and others   | file                                           | none                                                             |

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

## Results

Final run on the committed code, 2026-12-14:

- `composer ci:check`: passed. `npm run check`, `types:check` (after `php artisan wayfinder:generate --with-form`), Pint, PHPStan 0 errors, full suite 1326 passed, 11329 assertions.
- `composer validate --no-check-publish`, `tests/Arch`, `composer audit`: passed.
- Migrations on a fresh PostgreSQL database: upgrade from `b0a6fa0`, rollback of the 9 phase migrations and reapply passed. Rollback differs from the base schema only in the position of `companies.portal_enabled`. Not tested with existing rows.

## Open

- The first phase migration drops `companies.portal_enabled`. Its values are lost on upgrade.
- Base of this branch is `b0a6fa0`. `main` has moved to `906bea3`. The auditor must rebase.
- `NullCityLedgerSettlement` and `NullReservationInvoiceLookup` are never bound. `AddRatePlanCompanies` is used only by tests.
- The dashboard lists pending invitations, but they can only be answered from the emailed link.
