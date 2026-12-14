# Phase 17 slice 3: Owner statements, payments and forecast

## Built

- One calculator, `OwnerStatementCalculator`, for drafts, the monthly list, issuing, the PDF and the forecast.
- Issue one statement, issue all, reissue (new revision), void with a reason.
- Frozen issued statements: figures and snapshot cannot change, enforced by a database trigger.
- Owner payments: append-only history per owner and month, kept across revisions.
- Statement PDF from the frozen snapshot through `SafePdfFactory`.
- Twelve-month forecast from the same calculator. Nothing is stored.
- Revenue base, default share and OTA commission settings were added in slice 1 and are read here.

## Ported from estatell

| estatell file                                    | Roommah file                                                                                                          | Change                                                                                                               |
| ------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `OwnerStatementCalculator`                       | `app/Services/Owners/OwnerStatementCalculator`                                                                        | Same formula and rounding points. Many owners and one owner share one code path. Costs come from the exact allocator |
| `OwnerStatementRows` (348 lines)                 | `OwnerStatementDirectory`, `OwnerStatementDetail`, `StatementDifferences`, `StatementSnapshot`, `OwnerStatementMonth` | Split by job                                                                                                         |
| `IssueOwnerStatement`, `IssueAllOwnerStatements` | `app/Actions/Owners/*`                                                                                                | Refusals throw `ActionRefused`. Locks the owner row, then the latest revision                                        |
| `RecordOwnerPayment`, `OwnerPayouts`             | `RecordOwnerPayment`, `OwnerPaymentReader`                                                                            | Append-only entries instead of one updated row                                                                       |
| `OwnerStatementPdf`                              | `app/Services/Owners/OwnerStatementPdf`, `resources/views/pdf/owner-statement.blade.php`                              | Hardened factory. The view escapes every value and has no raw HTML                                                   |
| `UnitOwnerScope`                                 | `app/Services/Owners/UnitOwnerScope`                                                                                  | Static `contractsFor` and `nightsFor` take many owners. Slice 4 reuses it                                            |

## Left out

- Owner-side payment claims ("I've paid", status Awaiting confirmation): the portal is read only. The status is not ported.
- Owner-side bank editing, the "How to pay" panel, and staff "view as" rules: not in this phase.
- Statement emails, breakdown tables and the booking list inside the PDF: the snapshot holds no booking, by design (owner privacy).

## Fixed while porting

| ID or new | Problem                                                                      | Fix                                                                                                                                                 | Test                                                      |
| --------- | ---------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------- |
| New       | Issued figures were frozen by code only                                      | `owner_statements_frozen` trigger refuses any change to figures, snapshot or keys, and any delete. CHECK that owner plus operator equals net        | `OwnerStatementLifecycleTest`                             |
| New       | Duplicate or concurrent issue                                                | Owner row lock, expected revision, partial unique index on one issued row per owner and month                                                       | `OwnerStatementRaceTest` (two processes), lifecycle tests |
| New       | Payment rows were updated in place                                           | Append only, trigger refuses update and delete. The newest entry is where the payment stands                                                        | lifecycle tests                                           |
| New       | A payment could be recorded for any amount or date                           | Amount cannot exceed the owner amount, a future date is refused in the property's own time zone, nothing is payable on a zero or negative statement | lifecycle tests                                           |
| New       | Void did not exist                                                           | Void keeps the row with who and why. Refused while the month's payment shows money moving or paid                                                   | lifecycle tests                                           |
| New       | A share could change after issue only when a statement existed for the dates | `SetOwnershipShare` now refuses while any issued or superseded statement covers the ownership's months. A voided one frees it                       | lifecycle tests                                           |

## Behavior changes

- **Costs reconcile to the sen** (slice 2, D-025). A statement's cost lines are exact shares, so a worked example can differ by a sen from estatell in months with a handover. The reference RM2,639.00 and RM2,429.00 examples are unchanged.
- **Voiding** is new. A voided month is not offered by Issue all and is issued again one statement at a time, as the next revision.
- **Payments** are a history, not one editable row. Pending is the absence of an entry. A paid month changes only by recording Failed or returned.
- The owner never receives the operator amount: it is in the `owner_statements` row for staff only, never in the snapshot.

## Financial calculation and rounding rules

Per ownership and month, in whole sen with `brick/math`:

1. Revenue is the sum of the stored nightly amounts (`unit_nights.amount`) of Confirmed, Checked in and Checked out units inside the ownership dates. After OTA each night is multiplied by `(100 - commission) / 100`, where commission is the booking source's percent for OTA sources and 0 otherwise. The sum is rounded **once**, half away from zero.
2. Costs are the ownership's exact shares of every cost that applies (slice 2). No rounding.
3. Net is revenue minus costs and may be negative.
4. Owner amount is net times the share, rounded half away from zero. Operator amount is net minus owner amount.
5. Totals are sums of the rounded lines. The database CHECK `owner_amount + operator_amount = total_net` enforces the last rule.

Worked example from the reference: before OTA RM2,639.00, after OTA RM2,429.00 (tested). Negative months are kept and read as "due from owner".

## Lifecycle

- Only a month before the business date's month can be issued. No business date means the property's own today is used for display, and issuing needs a business date.
- Issue: owner row locked, latest revision locked, `revision` must equal the latest the user saw (0 for none), else 409. The previous issued revision becomes Superseded.
- Issue all: Not issued and Out of date rows only. Each owner is its own transaction, so one refusal leaves the others issued. Costs and base are read once.
- Void: latest issued revision, reason required, stale revision refused with 409.
- Out of date: today's revenue, costs, owner amount or revenue base differ from the issued revision. Staff see it. Owners never will.

## Schema

| Migration                                         | Content                                                                                       |
| ------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| `2026_12_15_030000_create_owner_statements_table` | Statement table, composite owner foreign key, CHECKs, one-issued unique index, frozen trigger |
| `2026_12_15_030100_create_owner_payments_table`   | Append-only payment entries, CHECKs for paid and on hold, trigger                             |

## Permissions

`owner_statements.view` reads the list, detail, PDF and forecast. `owner_statements.manage` issues, voids and records payments. Both need the `unit-owners` flag on and a live property.

## Frontend contract

| Method and URL                                         | Route name                          | Page component                      | Props                                                                                                 | Permission |
| ------------------------------------------------------ | ----------------------------------- | ----------------------------------- | ----------------------------------------------------------------------------------------------------- | ---------- |
| `GET /p/{code}/finance/owner-statements?month=YYYY-MM` | `finance.owner-statements.index`    | `finance/owner-statements/index`    | `page: OwnerStatementIndexData`, `statuses`, `canManage`                                              | view       |
| `GET .../{unitOwner}/{month}?revision=n`               | `finance.owner-statements.show`     | `finance/owner-statements/show`     | `detail: OwnerStatementDetailData`, `bank` (masked), `paymentStatuses`, `paymentMethods`, `canManage` | view       |
| `GET .../{unitOwner}/forecast`                         | `finance.owner-statements.forecast` | `finance/owner-statements/forecast` | `ownerName`, `months: ForecastMonthData[]`, `currency`                                                | view       |
| `GET .../{unitOwner}/{month}/pdf?revision=n`           | `finance.owner-statements.pdf`      | none (PDF)                          | none                                                                                                  | view       |

Data classes: `OwnerStatementIndexData`, `OwnerStatementRowData`, `OwnerStatementDetailData`, `StatementContentData`, `StatementLineData`, `StatementCostData`, `OwnerPaymentData`, `ForecastMonthData`.

| Form route                              | Fields and rules                                                                                                                                                                                                                 | On success                         | On refusal                                                                                 |
| --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------- | ------------------------------------------------------------------------------------------ |
| `POST .../{unitOwner}/{month}/issue`    | `revision` (0 to 32767, the latest the page showed)                                                                                                                                                                              | Toast, back                        | 409 when stale. Open month, no units refused                                               |
| `POST .../{month}/issue-all`            | none                                                                                                                                                                                                                             | Toast with counts and each refusal | Open month refused                                                                         |
| `POST .../{unitOwner}/{month}/void`     | `revision`, `reason` (300)                                                                                                                                                                                                       | Toast                              | Stale, not issued, or payment holds money                                                  |
| `POST .../{unitOwner}/{month}/payments` | `status` (processing, partial, paid, on_hold, failed), `amount` (paid and partial, up to 2 decimals, positive), `paid_on` (`Y-m-d`, not in the future), optional `method`, `reference` (120), `note` (500, required for on hold) | Toast                              | No issued statement, overpayment, nothing due, a paid month changed to anything but failed |

`month` is `YYYY-MM`, years 2000 to 2099. Anything else answers 404, as do ids from another property, an unknown `revision` and a revision of another owner.

## Results

Run in the worktree against `roommah_phase17_test`, after the last code edit:

- `php artisan test --compact tests/Feature/Owners tests/Unit/Owners tests/Arch`: 178 passed, 991 assertions.
- `vendor/bin/phpstan analyse --memory-limit=1G`: 0 errors.
- `vendor/bin/pint --dirty`, `npm run check`, `composer lint:check`, `git diff --check`: passed before the commit.
- The full suite was not rerun for this slice. It runs once with `composer ci:check` after all slices.

## Open

- The PDF layout is plain and uses the default font. Chinese owner names need a font choice from the owner.
- No statement email or delivery. Add when the owner asks.
- The forecast does not prorate a booking that started in an earlier month: it counts nights dated inside each month, as estatell does.
