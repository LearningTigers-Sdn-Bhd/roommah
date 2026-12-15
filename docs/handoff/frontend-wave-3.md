# Frontend wave 3: back office

Branch `feat/back-office-pages`. Staff only. No price, tax, balance, posting or provider rules changed. See the integration section for browser results.

## 1. Night audit

- `night-audit/panel`: new authorized GET on NightAuditController returns the existing AuditPanel as `panel`. The JSON routes remain available. ManualAuditTest covers property isolation, denied staff and operator-only readiness.
- Staff can inspect blockers, fees, warnings, schedule, current progress and the last result. Entry actions open reservations, folios and checkout, preview check-in, assign, extend, mark no-show, retry charges or dismiss with a reason. Run, force with a reason and resume use the current date id and attempt. Polling refreshes the shared business date. No posting logic in the client.
- Verified: npm check, types and production build, composer lint, dirty Pint, PHPStan (0 errors), composer audit (no advisories), NightAudit Pest (87 passed, 675 assertions).

## 2. Reports

- DailyReportController: reports/daily-report uses overview, filters, tabs and new reports menu. ReportRegistry excludes unavailable and restricted definitions. The daily charges shortcut clamps long ranges to its 31-day limit and labels the change.
- ReportPageController (reports/show) and GuestListController (reports/guest-list): ReportPageData, guest tab counts, server dates, groups, sort, pagination, totals, notes, chart breakdowns and column layouts. New fixedOrder disables sorting where the report controls order. All 30 registry definitions use the same viewer, including meal summary, manifests and facilities when enabled.
- Staff can download all matching or selected rows as PDF, CSV or Excel. Layout managers can preview a PDF, change orientation, reorder, align, hide, save and reset columns. The server logs exports and controls document access.
- Verified: npm check, types, production build and composer lint passed. Dirty Pint fixed imports and spacing. PHPStan clean, composer audit clean, Reports Pest 99 passed (627 assertions).

## 3. E-invoices

- EInvoiceSubmissionController: finance/e-invoices/index (submissions, filters) and show (submission). Search document number, scope, status, page, inspect validation, timestamps, reference and failure reason. Reconcile pending or submitted documents, retry invalid source documents after review, cancel and issue credit/refund notes. The signed document, buyer snapshot and raw rejection payload stay private. No document download route exists.
- EInvoiceSettingsController: finance/e-invoices/settings (settings). Supplier, environment, live confirmation, enablement, consolidation and write-only credentials. EInvoiceMonthlyController handles consolidation. EInvoiceFolioController is linked from closed company folios. City ledger source action is shared with the invoice page.
- Backend: scoped filters, source IDs and credential presence only. Validation no longer stores submitted credentials in session old input. No changes to sending or calculation.
- Verified: npm check, types, production build and composer lint passed. Dirty Pint fixed imports and PHPDoc. PHPStan and composer audit clean. EInvoice Pest 30 passed, 199 assertions, fake gateway only. No live LHDN or credential checks.

## 4. Owner finance, property costs and payouts

- OwnerStatementController: finance/owner-statements/index (page, statuses, canManage), show (detail, bank, payment options, canManage), forecast (ownerName, months). Month and status filters, current figures, historical revisions, changes, masked bank and payment history, issue all, issue/reissue, void, payment updates, revision-specific PDFs and 12-month forecast.
- PropertyCostController: finance/property-costs/index uses costs, month, rooms and category, recurrence, scope and allocation options. Create, edit, choose units, stop and archive with confirmation.
- PropertyPayoutController: finance/payouts/index (summary, bookings, totals, filters, periods), vouchers (vouchers), voucher (voucher and totals). Staff can filter commissions, inspect approved, paid and carried-forward records, and print or save a voucher. Approving and marking vouchers paid are platform-admin actions, not staff actions.
- Backend: payout filters and shared propertyFeatures.payouts use the same visibility check as the route. Voucher lists no longer serialize private bank snapshots.
- Verified: npm check, types, production build and composer lint passed. Pint and PHPStan passed after typing corrections. Parallel PropertyPayoutsTest and ReservationContextTest passed separately (5 + 2 tests, 107 assertions); composer audit clean.

## 5. Company accounts

- CompanyController and CompanyBulkController: city-ledger/companies/index, show and bulk. Search, status filter, create, edit, bulk create, tax and billing details, direct billing, terms, credit exposure, reminders and overrides, suspension and reactivation. Props: companies, filters, company, exposure, rates, types, markets, portalStatus and invitationExpired.
- CompanyPortalLoginController: invite, replace, renew expired access or remove the single login and set the cancellation cutoff. No portal pages. CompanyRatePlans and RatePlanCompanyController: read eligible rates, link to plan membership and change desk and portal access for selected plans.
- Backend: scoped portal login lookup and safe invitation state. Verified: npm check, types, production build and composer lint passed. Dirty Pint fixed test imports; PHPStan and composer audit clean. CompanyDirectoryTest: 8 passed (63 assertions).

## 6. City ledger invoices

- ArInvoiceController: city-ledger/invoices/index uses invoices, filters, statuses and types; show uses invoice and action grants. Search by company or number, inspect frozen lines, blockers, linked credits and allocations, open PDFs and receipts, issue credits, reverse allocations with a reason, void or void and reopen. Event invoices use the event-specific reopen route. Live company invoices support confirmed LHDN submission.
- ReservationSettlementController and ReservationFolioController: eligible company folios expose canSettle, creditWarning and arInvoiceId. A clerk without company.view returns to the folio after settlement. Group check-out links to the separate settlement instead of offering an always-refused combined operation. Reservation details link to the company. Invoice details expose nested IDs, source links and server eligibility. No posting changes.
- Verified: npm check, types, production build and composer lint passed. Dirty Pint fixed imports and formatting. PHPStan and composer audit clean. CityLedger, FolioStatementAndOperationsTest and GroupCheckOutTest: 79 + 8 + 9 passed, 658 assertions.

## 7. Payments and credit control

- ArPaymentController supplies company, payments with active allocations, open invoices, methods and slips. The payment form checks the reference before confirmation, preserves input on refusal and reuses its idempotency key. Staff can print a receipt, allocate, reverse an allocation with a reason, void an unallocated payment and review proof files.
- CompanyStatementController supplies the company and statement for the selected dates. AgingController supplies the dated report and totals. Both offer PDF downloads. Aging also offers CSV and opens each company's statement at the selected date.
- PaymentsDueController supplies scheduled amounts and the latest reminder for each booking. Notices remain automatic. CancellationRequestController lists unanswered requests. Resolving a request leaves the reservation intact.
- Reservation creation, changes to company stay dates and check-in accept an override reason for authorized staff. UnitCheckInPreview reports whether the actor can override. Shared preview requests handle field errors and business refusals.
- Behavior changes. Check-in rejects unauthorized credit overrides at both request and action level. Automatic allocation now requires the same permission as manual allocation. A clerk who only records payments can still leave credit on account.
- Verified locally with 82 CityLedger tests (498 assertions), 10 PaymentProof tests (56 assertions) and 7 CheckInAndAssignment tests (71 assertions). The allocation permission test failed before the fix with a redirect instead of 403. Pint, PHPStan, npm check, types, production build, composer lint and dependency audit passed.

## 8. Navigation and integration

Staff navigation now groups reports, city ledger, e-invoices, owner statements and payouts under Back office. Night audit sits under Operations. Staff need the matching permission. Night audit and owner statements require a live property. Owner statements and payouts also require their respective availability flags. Support sessions have no back office links. The City ledger tabs connect the five overview pages. Account tabs connect a company to its payments and statement.

### Page and action coverage

Paths are relative to `resources/js/pages`. The numbered sections above list the controllers and props.

| Page                                | Staff workflow                                                                                                          |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `night-audit/panel`                 | Review blockers, fix stays, open the flagged folio, retry or dismiss exceptions, run, force, resume and inspect results |
| `reports/daily-report`              | Choose dates, inspect totals, open guest lists or a permitted report                                                    |
| `reports/guest-list`                | Switch lists, filter, sort, select and export                                                                           |
| `reports/show`                      | Filter and group, sort, page, inspect trends, configure layouts, preview, reset and export                              |
| `finance/e-invoices/index`          | Search and filter submissions, consolidate a month                                                                      |
| `finance/e-invoices/show`           | Check status, retry eligible sources, cancel or issue a credit or refund note                                           |
| `finance/e-invoices/settings`       | Edit supplier, environment and credentials                                                                              |
| `finance/owner-statements/index`    | Filter monthly figures, issue in bulk, open costs and forecasts                                                         |
| `finance/owner-statements/show`     | Inspect revisions, issue, reissue, void, record payment status and download                                             |
| `finance/owner-statements/forecast` | Review the owner's 12-month outlook                                                                                     |
| `finance/property-costs/index`      | Create, edit, stop and archive costs                                                                                    |
| `finance/payouts/index`             | Filter commissions and bookings, open vouchers                                                                          |
| `finance/payouts/vouchers`          | Browse approved and paid vouchers                                                                                       |
| `finance/payouts/voucher`           | Inspect totals and print                                                                                                |
| `city-ledger/companies/index`       | Find, create and manage companies                                                                                       |
| `city-ledger/companies/bulk`        | Validate and create multiple accounts                                                                                   |
| `city-ledger/companies/show`        | Edit terms, access, invitations and rate plan availability                                                              |
| `city-ledger/invoices/index`        | Search and filter invoices and credit notes                                                                             |
| `city-ledger/invoices/show`         | Inspect entries, download documents, credit, void, reopen, reverse allocations and submit eligible e-invoices           |
| `city-ledger/companies/payments`    | Review, record, allocate, reverse, void, print and review proofs                                                        |
| `city-ledger/companies/statement`   | Inspect dated entries, opening and closing balances, aging and PDF                                                      |
| `city-ledger/aging`                 | Inspect aged balances, open statements, export CSV and PDF                                                              |
| `city-ledger/payments-due`          | Review due dates, overdue amounts and scheduled reminder history                                                        |
| `city-ledger/cancellation-requests` | Review requests and mark them answered                                                                                  |

### Executor review

Base `e0d6342`. Reviewed the branch against the Wave 3 plan and the applicable checks in `docs/audit.md`. See the independent audit below.

- Fixed the missing authorization in `RecordArPaymentRequest::authorize`. A clerk with payment rights could submit `allocate=true` despite the hidden option. The new CityLedgerPagesTest checks denial before posting, a permitted unallocated receipt and an authorized automatic allocation.
- Fixed `features/night-audit/readiness.tsx`. With a checked-out unit and an unpaid master folio, both warnings opened the same default folio. Chromium reproduced this before the fix and verified that the links now select distinct folio IDs. Each warning now shows its balance once.
- The first CI run found 31 queries on the folio ledger. Payout visibility now checks active periods and visible vouchers in one query. The property list filters active memberships in the same query. The original limit of fewer than 30 queries passes unchanged. Reran money reports, property access, payouts and the owner portal locally. All 62 tests passed with 538 assertions.
- Verified the staff sidebar, ledger tabs, route permissions, feature flags, financial display, source links, property scoping, credential handling and report definitions. No new package, schema or provider configuration. No change to money calculations.
- Shared files for the portal review include staff navigation, the staff layout, shared page props, the data table and the shared preview hook. Check these against the portal branch during integration. No changes were made in that worktree.

### Verification

- Local Chromium used production assets and HTML generated by Laravel's test kernel in a rolled-back PostgreSQL transaction. At 1366 px light and 390 px dark, 54 responses per size had one main heading, no page errors and no horizontal document overflow. These cover all 24 back office page components, all 30 report definitions and a restricted housekeeping dashboard.
- Inspected owner, manager and housekeeping navigation. Checked the receipt review, duplicate-reference warning, editing after review, allocation selection and void confirmation. A simulated HTTP 422 preserved the reference and amount. Browser tests did not post payments.
- Final local build and TypeScript passed sequentially after concurrent checks timed out. Vite warned about the main bundle size and optional font fallback optimization. The focused Pest results are above. PHPStan reported no errors. Composer audit reported no advisories. The local full suite was stopped under heavy machine load. Use the PR's eight test jobs for the complete result.
- No live MyInvois calls, external payments or production data. Browser testing used captured test responses, so live queue progress, real exports, every write and restrictive role combination, Safari, Firefox and screen readers remain unverified.

### Independent audit

PASS after two fixes. A different model from the builder read the full backend diff, the routes and the action forms.

- Fixed `features/finance/property-costs/cost-table.tsx`. The table cells depended on the whole page props object, which is new on every visit. A refused edit remounted the dialog, so it closed with no reason shown and lost the input. Edit also reloads after Stop repeating, so it cannot restore the old end month.
- Fixed `features/finance/owner-statements/statement-actions.tsx`. After a reissue on the same page, Void still sent the previous revision and the server refused it as stale.
- Checked property scope, permissions, credential handling, the check-in credit override, the allocation permission, invoice void and credit rules, and stale form state in the other dialogs. No other finding.
- The cause of the first bug was confirmed in the React Compiler output. The fixes were not exercised in a browser and have no automated test, because the repository has no frontend test runner.
