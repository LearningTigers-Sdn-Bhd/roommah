# Phase 17 slice 4: Owner portal

## Built

- Owner invitation by email: single-use token (hash only, 72 hours), the owner chooses their own password.
- Existing owner login: sees a pending invitation in the portal and accepts or declines it.
- `EnsureUnitOwnerAccess` (`unit-owner` middleware) on `/owner/{property}`.
- Portal pages: property list, dashboard, calendar, stays, summary, statements, one statement, statement PDF, forecast.
- `/dashboard` sends an owner login to `/owner`.
- Read only: no write route exists for business data.

## Ported from estatell

| estatell file                                                        | Roommah file                                                   | Change                                                                                                                              |
| -------------------------------------------------------------------- | -------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `EnsureUnitOwnerAccess`                                              | `app/Http/Middleware/EnsureUnitOwnerAccess`                    | Resolves the property from its code itself, checks login, live property, feature, active link and unarchived owner on every request |
| `UnitOwnerScope`                                                     | `app/Services/Owners/UnitOwnerScope` (slice 3) plus `blocks()` | Static helpers take many owners. Rooms of bed types are excluded in one place                                                       |
| `OwnerCalendar`, `OwnerStays`, `OwnerSummary`, `OwnerDashboardStats` | `app/Services/Owners/*`                                        | Calendar, summary and stats share `OwnerNightFacts`: three queries per page whatever the number of rooms                            |
| `OwnerProperties`                                                    | `app/Services/Owners/OwnerProperties`                          | Features are loaded for all properties at once                                                                                      |
| `Accept/DeclineUnitOwnerLink`                                        | `app/Actions/Owners/*`                                         | Row lock, consent only by the login the invitation is for                                                                           |
| `SetUnitOwnerLogin` temporary password                               | `ActivateUnitOwnerAccount`                                     | The owner sets the password. No temporary password is stored, sent or exported (SEC-01)                                             |

## Left out

- Owner bank page, "I've paid" claims, the "How to pay" panel, owner-side payments: the portal is read only.
- Temporary passwords, password slips and exports (SEC-01, D-010).
- Logo route for owners and an owner layout file: frontend work.

## Fixed while porting

| ID or new | Problem                                          | Fix                                                                                                                                                                               | Test                                             |
| --------- | ------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------ |
| SEC-01    | Owners got a stored, readable temporary password | Invitation by token hash, the owner picks the password, the token is cleared on use                                                                                               | `OwnerInvitationTest`                            |
| New       | Invitation replay and parallel use               | Row lock on the link, token cleared, unique indexes                                                                                                                               | `OwnerInvitationTest` (replay, expiry, 72 hours) |
| New       | Account linking without consent                  | A new email creates its own account only from the invitation. An existing owner login must accept in the portal. Staff, admin and company accounts are refused at invitation time | `OwnerInvitationTest`, `UnitOwnerStaffTest`      |
| New       | Public activation could be hammered              | `throttle:10,1` on the activation routes, `throttle:20,1` on accept and decline                                                                                                   | `OwnerInvitationTest`                            |
| New       | Guest data in owner pages                        | Queries select counts, dates, status and source name only. Data classes are allowlists. A sweep over every page checks the whole payload and the PDF                              | `OwnerPortalTest` privacy test                   |
| New       | A malformed link id reached the database (500)   | Link ids resolve through the login's own links with the global 18-digit route pattern                                                                                             | `OwnerInvitationTest`                            |
| New       | Staff or another owner could open an owner page  | The middleware returns 404 unless the login is an owner login with an active link at the property                                                                                 | `OwnerPortalTest`                                |

## Behavior changes

- The forecast is shown to owners only when the property shows amounts to owners, as in estatell.
- Issued statements are always visible to their owner (latest issued revision only). Drafts, superseded and voided revisions never are.
- Declining an invitation revokes it. The property can invite again.
- `/dashboard` redirects an owner login to `/owner`. Staff are unchanged.
- The owner's ownership share is shown inside their own statements only, not on the dashboard units.

## Authorization rules

- Every owner route needs `auth`, `verified` and, under a property, `unit-owner`: an owner login, not deactivated, a live property, the `UnitOwners` flag on, an active link at that property, an unarchived owner. Anything else answers 404.
- The owner always comes from the link found for the signed-in login. No owner id is read from the URL or the body. A `room` filter is checked against the owner's own rooms and a miss answers 404.
- One login may hold links at many properties and sees only its own owner's data at each.

## Schema

No new tables. `unit_owner_users` (slice 1) holds the invitation and its outcome.

## Frontend contract

| Method and URL                                 | Route name                 | Page component                                              | Props                                                                                                                                                                                 | Notes                                                                        |
| ---------------------------------------------- | -------------------------- | ----------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| `GET /owner`                                   | `owner.index`              | `owner/index`                                               | `properties: OwnerPropertyData[]`, `invitations: OwnerInvitationData[]`                                                                                                               | Redirects to the property when there is exactly one and no invitation        |
| `POST /owner/links/{link}/accept`              | `owner.links.accept`       | none                                                        | none                                                                                                                                                                                  | Throttled                                                                    |
| `POST /owner/links/{link}/decline`             | `owner.links.decline`      | none                                                        | none                                                                                                                                                                                  | Throttled                                                                    |
| `GET /owner/invitations/{token}`               | `owner.invitations.show`   | `owner/accept-invitation` or `owner/invitation-unavailable` | `email`, `propertyName`, `ownerName`                                                                                                                                                  | Guest only                                                                   |
| `POST /owner/invitations/{token}`              | `owner.invitations.accept` | none                                                        | none                                                                                                                                                                                  | `name`, `password`, `password_confirmation`. Signs in, redirects to `/owner` |
| `GET /owner/{code}`                            | `owner.show`               | `owner/show`                                                | `propertyName`, `propertyCode`, `ownerName`, `units: OwnerUnitData[]`, `stats: OwnerDashboardStatsData`, `nightlyBookings`, `upcoming: OwnerStayRowData[]`, `showAmounts`, `currency` |                                                                              |
| `GET /owner/{code}/calendar?month=YYYY-MM`     | `owner.calendar`           | `owner/calendar`                                            | `month`, `days`, `rows: OwnerCalendarRowData[]`, `today`                                                                                                                              | 24 months back, 12 ahead, else 404                                           |
| `GET /owner/{code}/bookings?from&to&room&page` | `owner.bookings`           | `owner/bookings`                                            | `stays` (paginator of `OwnerStayRowData`), `from`, `to`, `room`, `showAmounts`                                                                                                        | Range over 366 days is a 422                                                 |
| `GET /owner/{code}/summary?year=YYYY`          | `owner.summary`            | `owner/summary`                                             | `year`, `months: OwnerMonthSummaryData[]`, `currentMonth`, `showAmounts`                                                                                                              | 2 years back to 1 ahead                                                      |
| `GET /owner/{code}/statements`                 | `owner.statements`         | `owner/statements`                                          | `statements: OwnerPortalStatementData[]`, `forecastEnabled`                                                                                                                           |                                                                              |
| `GET /owner/{code}/statements/{month}`         | `owner.statements.show`    | `owner/statement`                                           | `statement: StatementContentData`, `payment: OwnerPortalPaymentData`, `revision`                                                                                                      |                                                                              |
| `GET /owner/{code}/statements/{month}/pdf`     | `owner.statements.pdf`     | none (PDF)                                                  | none                                                                                                                                                                                  |                                                                              |
| `GET /owner/{code}/forecast`                   | `owner.forecast`           | `owner/forecast`                                            | `months: ForecastMonthData[]`, `currency`                                                                                                                                             | 404 unless amounts are shown                                                 |

Validation: `month` is `YYYY-MM` (2000 to 2099). The token is 20 to 100 letters and digits. A bad value answers 404, or a field error for the stays filters.

Invitation form: `name` (255), `password` (framework defaults, confirmed). The email is the invitation's and cannot be sent.

## What an owner never receives

Guest names, emails, phones, identity documents and notes, confirmation codes and references, other rooms of a booking, other owners, the operator amount, the cost pool, internal payment notes and bank snapshots, raw models, snapshots and token hashes. A test fetches every page and the PDF and searches the whole payload for each.

## Results

Run in the worktree against `roommah_phase17_test`, after the last code edit:

- `php artisan test --compact tests/Feature/Owners/OwnerPortalTest.php tests/Feature/Owners/OwnerInvitationTest.php`: 41 passed, 438 assertions.
- Before the last typing-only edit: `tests/Feature/Owners tests/Unit/Owners tests/Arch` plus the dashboard, auth, staff and exception tests: 288 passed, 1797 assertions.
- `vendor/bin/phpstan analyse --memory-limit=1G`: 0 errors.
- The full suite and `composer ci:check` run once after all slices.

## Open

- A deactivated owner login is signed out by the global middleware, as for staff. No owner-specific message exists.
- The invitation email for a new login links to `owner.invitations.show`. Frontend pages for `owner/*` are the owner's work.
- Owner payments status shows `Pending` until staff record an entry. "Awaiting confirmation" is not ported.
