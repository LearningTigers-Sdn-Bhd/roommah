# Phase 20 slice 6: Admin dashboard

## Built

- The admin dashboard reads property totals by status, six months of Malaysia-calendar sign-ups and go-lives, and the five most recent property events.
- The to-do list links pending approval, idle onboarding, late night audits, quiet properties, channel errors and delivery errors. It counts recent sign-in lockouts.
- Admin search finds properties by code, name or city and bookings by exact reference or short code. Booking hits open the audited support entry point.

## Ported from estatell

| estatell file                                                             | Roommah file                                                                                               | Change                                                                                |
| ------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| `Services/Platform/AdminDashboardSummary.php`, `AdminDashboardTrends.php` | `app/Services/Onboarding/AdminDashboardSummary.php`                                                        | Read status, signup and go-live data without introducing commission revenue.          |
| `Services/Platform/AdminDashboardTodo.php`                                | `app/Services/Onboarding/AdminDashboardTasks.php`                                                          | Use Roommah's current operational records and existing admin routes.                  |
| Admin property and reservation search                                     | `app/Services/Onboarding/AdminDashboardSearch.php`, existing `app/Services/Property/PropertyDirectory.php` | Reuse escaped property search and return exact booking references without guest data. |

## Left out

Platform commission revenue, payouts and webhook deliveries belong to phase 21. Public contact enquiries are outside Roommah. Lockouts show a count because Roommah has no platform-wide sign-in log page.

## Fixed while porting

| ID or new      | Problem                                                                                    | Fix                                                                                                                                                           | Test                 |
| -------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------- |
| Admin search   | Wildcards could broaden property search, and guest details could leak from booking search. | Escape wildcard characters for properties and expose only exact booking references. Require platform admin authorization and confirmed two-factor for search. | `AdminDashboardTest` |
| Monthly trends | UTC month boundaries would count some Malaysian evening sign-ups in the wrong month.       | Group by Malaysia calendar month and keep fixed-size result sets.                                                                                             | `AdminDashboardTest` |

## Behavior changes

Recent booking search returns a property support link rather than a direct reservation preview. Support can open the property's bookings list through the existing audited flow. Dashboard growth and to-do props are deferred independently of the page shell.

## Frontend contract

| Method and URL            | Route name        | Page component    | Props                                                                                                                                                                                                                          | Permission                                                              |
| ------------------------- | ----------------- | ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------- |
| GET `/admin`              | `admin.dashboard` | `admin/dashboard` | Deferred `summary: AdminDashboardSummaryData` and `todo: AdminDashboardTask[]`. Summary includes `propertyCount`, `statuses`, `growth`, `recent`. Each task has a key, label, count, nullable link and optional property code. | Platform admin                                                          |
| GET `/admin/search?q=...` | `admin.search`    | JSON              | `hits: AdminSearchHit[]`. Each hit has kind, label, property code, property name and URL.                                                                                                                                      | Verified platform admin with 2FA. Rate limited to 60 requests a minute. |

No writes. Search takes a term between 2 and 100 characters. Unauthorized admin requests return 404. Missing two-factor authentication returns 403 for JSON. Invalid search input returns field errors.

## Results

Pint and PHPStan passed. Focused platform tests passed with 30 tests and 321 assertions on the isolated database. Composer audit reported no security vulnerability advisories.

The final branch was rebased onto `ffe7ecc4ed92597a2797e7fb54aeca2a2feb1689`, which includes city ledger and the AI assistant. The shared notification preferences and scheduled jobs retain both branches' behavior.

Phase verification on the rebased code:

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel --processes=3
{"tool":"pest","result":"passed","tests":1710,"passed":1710,"assertions":14309}

composer audit
No security vulnerability advisories found.
```

Wayfinder generation and TypeScript passed with generated files outside the worktree. All nine phase migrations applied, rolled back by explicit paths and reapplied on `roommah_onboarding_migrations_test`.

## Open

The owner builds the dashboard and search interface. The independent phase audit is pending.

## Audit

Verdict: PASS, after one small fix made during the audit.

- `/admin/partners/{partner}/resend` and `/admin/partners/{partner}/status/{status}` answered 500 for `abc`, `99999999999999999999` or `1e99999999`. PostgreSQL refused the text as a bigint. `partner` now uses the numeric route pattern, so these answer 404. Test: `PartnerAccessTest` malformed partner id, which fails without the fix.

SEC-17 is closed. Support access needs confirmed two-factor, owner consent, a reason and an active Owner to notify. It is read-only by route allowlist and safe methods, ends after 30 minutes or when the partner loses the property, and every audit entry names the real person.

Checked: Pint, PHPStan, the Onboarding, Platform, Partner, SupportAccess, Group, Notifications, Property, Staff, Reservations, BusinessDates and Arch tests, and `composer audit`. No `resources/js` or `resources/css` changes and no cut-list code. Each new route got bad ids and lists where text belongs. Only the partner routes failed.

Open, not blocking:

- An admin can approve go-live with any past opening date. estatell has the same rule. A lower limit is an owner decision.
- Group timeline, consolidated exports and the booking preview remain follow-ups, as the executor reported.
