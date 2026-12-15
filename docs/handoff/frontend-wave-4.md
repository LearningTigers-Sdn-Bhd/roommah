# Frontend wave 4: administration and portals

The executor started from `e0d6342` on `feat/admin-portals`. The pre-Opus audit below records the integration with the latest `main` and follow-up fixes.

Pest confirmed current_database() = roommah_wave4_testing and APP_ENV=testing before database resets. Separate dependencies, key, array cache/mail, synchronous queue. Full suite and dependency audit assigned to PR CI.

## Coverage matrix

51 render targets. Route names below include JSON actions and documents. Controller names omit Controller suffix. Existing not-live, suspended and partner invitation screens are integration points.

### 1. Platform

Status: done.

- **Pages (6):** `admin/dashboard`, `admin/admins/index`, `admin/settings/edit`, `admin/amenities/index`, `admin/mail-log/index`, `admin/mail-log/show`.
- **Features:** `features/admin/{admin-search,invite-admin,amenity-directory,amenity-editor,mail-filters}.tsx`, updated `layouts/admin/{admin-layout,nav}.tsx`.
- **Backend change:** Shared nullable `adminRequiresTwoFactor` on `admin.*` routes in `app/Http/Middleware/HandleInertiaRequests.php` with regression test in `tests/Feature/Platform/AdminTwoFactorTest.php`.
- **Checks:** `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`, `vendor/bin/phpstan analyse --memory-limit=1G` (0 errors), `tests/Feature/Platform` (31 passed, 345 assertions). Full suite and `composer audit` pending PR CI.

| Page                  | Controller       | Props                                                                                           |
| --------------------- | ---------------- | ----------------------------------------------------------------------------------------------- |
| admin/admins/index    | PlatformAdmin    | admins                                                                                          |
| admin/amenities/index | AdminAmenity     | amenities, categories, typeOptions                                                              |
| admin/dashboard       | AdminDashboard   | summary, todo                                                                                   |
| admin/mail-log/index  | AdminMailLog     | events, counts, filters, search, status, property, from, to, statuses, value, label, properties |
| admin/mail-log/show   | AdminMailLog     | event                                                                                           |
| admin/settings/edit   | PlatformSettings | settings                                                                                        |

Routes: `admin.dashboard`, `admin.admins.index`, `admin.admins.store`, `admin.admins.destroy`, `admin.amenities.index`, `admin.amenities.store`, `admin.amenities.categories.store`, `admin.amenities.categories.reorder`, `admin.amenities.categories.update`, `admin.amenities.categories.destroy`, `admin.amenities.reorder`, `admin.amenities.update`, `admin.amenities.active.update`, `admin.mail-log.index`, `admin.mail-log.show`, `admin.search`, `admin.settings.edit`, `admin.settings.update`.

### 2. Property administration

Status: done.

- **Pages (6):** `admin/properties/index`, `admin/properties/show`, `admin/properties/owner`, `admin/properties/go-live-review`, `admin/property-groups/index`, `admin/partners/index`.
- **Features:** `features/admin/{create-property-dialog,property-features-card}.tsx`.
- **Backend change:** Added `app/Services/Property/AdminPropertyFeatures.php`; updated `AdminPropertyController::show` to pass `features`, `partnerId`, and active `partners`; updated `AdminPropertyGroupController::index` to pass `availableProperties` (unassigned properties), with assertions in `AdminPropertyTest` and `PropertyGroupAccessTest`.
- **Checks:** `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`, PHPStan (0 errors), `tests/Arch`, `AdminPropertyTest` (7 passed), `PropertyGroupAccessTest` (3 passed). Full suite and `composer audit` pending PR CI.

| Page                            | Controller         | Props                                                                                        |
| ------------------------------- | ------------------ | -------------------------------------------------------------------------------------------- |
| admin/partners/index            | AdminPartners      | partners                                                                                     |
| admin/properties/go-live-review | AdminGoLiveReview  | property, progress, review, today                                                            |
| admin/properties/index          | AdminProperty      | properties, filters, search, status, type, sort, statuses, value, label, types, value, label |
| admin/properties/owner          | AdminPropertyOwner | property, code, name, hasOwner, invitation                                                   |
| admin/properties/show           | AdminProperty      | property, settings, ageGroups, licences, logo, property, photos, property, media             |
| admin/property-groups/index     | AdminPropertyGroup | groups                                                                                       |

Routes: `admin.partners.index`, `admin.partners.invite`, `admin.partners.resend`, `admin.partners.status`, `admin.properties.index`, `admin.properties.store`, `admin.properties.show`, `admin.properties.booking-engine-mode.update`, `admin.properties.channels.feature`, `admin.properties.door-locks.feature`, `admin.properties.facilities.feature`, `admin.properties.go-live`, `admin.properties.go-live.review`, `admin.properties.go-live.approve`, `admin.properties.go-live.reject`, `admin.properties.logo`, `admin.properties.meals.feature`, `admin.properties.owner.show`, `admin.properties.owner.invite`, `admin.properties.packages.feature`, `admin.properties.partner.update`, `admin.properties.photos.show`, `admin.properties.reactivate`, `admin.properties.self-check-in.feature`, `admin.properties.suspend`, `admin.properties.transportation.feature`, `admin.properties.unit-owners.feature`, `admin.properties.walk-in-booking.feature`, `admin.property-groups.index`, `admin.property-groups.store`, `admin.property-groups.update`, `admin.property-groups.properties.store`, `admin.property-groups.properties.destroy`.

### 3. Channel manager

Status: done.

- **Pages (5):** `admin/channels/index`, `admin/properties/channels`, `admin/properties/channels/connect`, `admin/properties/channels/map`, `property/channels/index`.
- **Backend changes:** None.
- **Checks:** `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`. Full suite and `composer audit` pending PR CI.

| Page                              | Controller             | Props                                                                                                                                                 |
| --------------------------------- | ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| admin/channels/index              | AdminOtaChannel        | channels                                                                                                                                              |
| admin/properties/channels         | AdminChannel           | status, otas, synced, failedBookings, alerts, recentBookings, certification, preview, rows, blockedReason, roomTypeCount, ratePlanCount, skippedCount |
| admin/properties/channels/connect | AdminChannelConnection | propertyCode, ota, id, name, fields, values                                                                                                           |
| admin/properties/channels/map     | AdminChannelConnection | propertyCode, connection, id, otaName, status, hotelId, unmappedRatePlanId, rows, options, rateParams, rateTypes, unmappedRatePlans, value, label     |
| property/channels/index           | Channel                | propertyCode                                                                                                                                          |

Routes: `admin.channels.index`, `admin.channels.store`, `admin.channels.reorder`, `admin.channels.update`, `admin.channels.active.update`, `admin.properties.channels.show`, `admin.properties.channels.alerts.resolve`, `admin.properties.channels.certification`, `admin.properties.channels.activate`, `admin.properties.channels.disconnect`, `admin.properties.channels.import-bookings`, `admin.properties.channels.mapping`, `admin.properties.channels.mapping.save`, `admin.properties.channels.pause`, `admin.properties.channels.rate-plans.remove`, `admin.properties.channels.room-types.rate-plans.remove`, `admin.properties.channels.room-types.remove`, `admin.properties.channels.unmapped-rate-plan`, `admin.properties.channels.full-refresh`, `admin.properties.channels.connect`, `admin.properties.channels.connect.store`, `admin.properties.channels.connect.test`, `admin.properties.channels.revisions.retry`, `admin.properties.channels.sync`, `channels.index`.

### 4. Commissions

Status: done.

- **Pages (5):** `admin/commissions/index`, `admin/commissions/vouchers/index`, `admin/commissions/vouchers/show`, `admin/properties/commissions`, `admin/settings/commissions`.
- **Backend changes:** None.
- **Checks:** `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`. Full suite and `composer audit` pending PR CI.

| Page                             | Controller         | Props                                           |
| -------------------------------- | ------------------ | ----------------------------------------------- |
| admin/commissions/index          | AdminCommission    | bookings, bookingTotals, cards, properties      |
| admin/commissions/vouchers/index | AdminVoucher       | vouchers, totals                                |
| admin/commissions/vouchers/show  | AdminVoucher       | voucher, lines, adjustmentKey                   |
| admin/properties/commissions     | PropertyCommission | property, commissionServices, commissionHistory |
| admin/settings/commissions       | CommissionRate     | commissionRates, commissionServices             |

Routes: `admin.commissions.index`, `admin.commissions.vouchers.index`, `admin.commissions.vouchers.show`, `admin.commissions.vouchers.adjustments.store`, `admin.commissions.vouchers.approve`, `admin.commissions.vouchers.paid`, `admin.properties.commissions`, `admin.properties.commissions.start`, `admin.properties.commissions.cancel`, `admin.properties.commissions.stop`, `admin.settings.commissions`, `admin.settings.commissions.rates.store`.

### 5. Setup and support

Status: done.

- **Pages (2):** `onboarding/wizard`, `support/view-as`. Reviewed existing `property/not-live` and `property/suspended`.
- **Features & shared updates:** `features/onboarding/onboarding-step-panel.tsx`; added persistent support-session notice and End Support Access action to `layouts/staff/staff-layout.tsx` (shared file — additive wrapper around `layout.children`).
- **Backend changes:** None.
- **Checks:** `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`. Full suite and `composer audit` pending PR CI.

| Page              | Controller    | Props                                                               |
| ----------------- | ------------- | ------------------------------------------------------------------- |
| onboarding/wizard | Wizard        | property, selectedStep, readOnly, requireApproval, review, progress |
| support/view-as   | SupportAccess | property, allowed, staff, reasons                                   |

Routes: `property.onboarding.basic-rate.update`, `property.onboarding.basic-rate.plans.store`, `property.onboarding.basics.update`, `property.onboarding.basics.settings.update`, `property.onboarding.charge-items.store`, `property.onboarding.charge-items.update`, `property.onboarding.check-in-essentials.update`, `property.onboarding.check-in-essentials.registration-card.update`, `property.onboarding.companies.store`, `property.onboarding.companies.update`, `property.onboarding.discounts.store`, `property.onboarding.discounts.update`, `property.onboarding.go-live.submit`, `property.onboarding.go-live.withdraw`, `property.onboarding.payment-methods.store`, `property.onboarding.payment-methods.update`, `property.onboarding.room-types.store`, `property.onboarding.room-types.update`, `property.onboarding.rooms.store`, `property.onboarding.rooms.update`, `property.onboarding.taxes.store`, `property.onboarding.taxes.update`, `property.onboarding.team.store`, `property.onboarding.show`, `property.onboarding.skip`, `property.onboarding.unskip`, `property.setup-recommendations.index`, `property.setup-recommendations.dismiss`, `support.access.end`, `support.access.show`, `support.access.start`.

### 6. Owner

Status: done.

- **Pages (10):** `owner/index`, `owner/show`, `owner/accept-invitation`, `owner/invitation-unavailable`, `owner/bookings`, `owner/calendar`, `owner/forecast`, `owner/statements`, `owner/statement`, `owner/summary`.
- **Layout:** Added `Summary` link to `layouts/owner/nav.ts`.
- **Backend changes:** None.
- **Checks:** `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`. Full suite and `composer audit` pending PR CI.

| Page                         | Controller           | Props                                                                                                 |
| ---------------------------- | -------------------- | ----------------------------------------------------------------------------------------------------- |
| owner/accept-invitation      | OwnerInvitation      | email, propertyName, ownerName                                                                        |
| owner/bookings               | OwnerBooking         | stays, from, to, room, showAmounts                                                                    |
| owner/calendar               | OwnerCalendar        | month, days, rows, today                                                                              |
| owner/forecast               | OwnerPortalStatement | months, currency                                                                                      |
| owner/index                  | Owner                | properties, invitations                                                                               |
| owner/invitation-unavailable | OwnerInvitation      | none                                                                                                  |
| owner/show                   | Owner                | propertyName, propertyCode, ownerName, units, stats, nightlyBookings, upcoming, showAmounts, currency |
| owner/statement              | OwnerPortalStatement | issued statement                                                                                      |
| owner/statements             | OwnerPortalStatement | statements, forecastEnabled                                                                           |
| owner/summary                | OwnerSummary         | year, months, currentMonth, showAmounts                                                               |

Routes: `owner.index`, `owner.invitations.show`, `owner.invitations.accept`, `owner.links.accept`, `owner.links.decline`, `owner.show`, `owner.bookings`, `owner.calendar`, `owner.forecast`, `owner.statements`, `owner.statements.show`, `owner.statements.pdf`, `owner.summary`.

### 7. Company

Status: done.

- **Pages (9):** `portal/dashboard`, `portal/invitations/show`, `portal/invitations/unavailable`, `portal/properties`, `portal/property`, `portal/bookings/index`, `portal/bookings/create`, `portal/bookings/show`, `portal/statements`.
- **Backend changes:** None.
- **Checks:** `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`. Full suite and `composer audit` pending PR CI.

| Page                           | Controller       | Props                                                                                       |
| ------------------------------ | ---------------- | ------------------------------------------------------------------------------------------- |
| portal/bookings/create         | PortalBooking    | company, id, name, ratePlans, today, currency, canBook                                      |
| portal/bookings/index          | PortalBooking    | company, id, name, bookings, canBook                                                        |
| portal/bookings/show           | PortalBooking    | company, id, name, booking, paymentSchedule                                                 |
| portal/dashboard               | PortalDashboard  | invitations, properties                                                                     |
| portal/invitations/show        | PortalInvitation | token, email, companyName, propertyName, needsPassword, signedIn                            |
| portal/invitations/unavailable | PortalInvitation | none                                                                                        |
| portal/properties              | PortalDashboard  | properties                                                                                  |
| portal/property                | PortalProperty   | company, id, name, status, status_label, cancel_cutoff_days, summary, canBook, businessDate |
| portal/statements              | PortalStatement  | company, id, name, statement, summary, invoices, payments, proofs, canSendProof, currency   |

Routes: `portal.dashboard`, `portal.invitations.show`, `portal.invitations.accept`, `portal.invitations.decline`, `portal.properties`, `portal.property`, `portal.bookings.index`, `portal.bookings.store`, `portal.bookings.create`, `portal.bookings.quote`, `portal.bookings.show`, `portal.bookings.cancel`, `portal.bookings.confirmation`, `portal.bookings.request-cancellation`, `portal.invoices.pdf`, `portal.payment-proofs.store`, `portal.payment-proofs.file`, `portal.payments.receipt`, `portal.statements`, `portal.statements.pdf`.

### 8. Partner and group

Status: done.

- **Pages (8):** `partner/properties/index`, `partner/properties/show`, `group/index`, `group/dashboard`, `group/forecast`, `group/property-reports`, `group/reports`, `group/reservations`.
- **Features & layout:** `features/group/group-performance-view.tsx`; added `Property reports` link to `layouts/group/nav.ts`.
- **Backend changes:** None.
- **Checks:** `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`. Full suite and `composer audit` pending PR CI.

| Page                     | Controller           | Props                                                              |
| ------------------------ | -------------------- | ------------------------------------------------------------------ |
| group/dashboard          | GroupInsights        | dashboard                                                          |
| group/forecast           | GroupInsights        | filters, forecast                                                  |
| group/index              | GroupInsights        | groups                                                             |
| group/property-reports   | GroupPropertyReports | group, id, name, report, reports, filters, page, result            |
| group/reports            | GroupInsights        | filters, report                                                    |
| group/reservations       | GroupBookings        | group, id, name, properties, excludedProperties, filters, bookings |
| partner/properties/index | PartnerProperties    | partner, name, properties                                          |
| partner/properties/show  | PartnerProperties    | partner, name, property                                            |

Routes: `group.dashboard`, `group.forecast`, `group.property-reports`, `group.reports`, `group.reservations`, `group.index`, `partner.index`, `partner.properties.show`.

### 9. Integration

Status: done.

- **Layout & navigation audit:** Verified `resources/js/app.tsx` portal layout routing across all 51 Wave 4 pages. Switched the 4 public invitation pages (`owner/accept-invitation`, `owner/invitation-unavailable`, `portal/invitations/show`, `portal/invitations/unavailable`) to `setLayoutProps()` so `AuthLayout` is never double-wrapped. Added `Summary` to `layouts/owner/nav.ts`, `Property reports` to `layouts/group/nav.ts`, and feature-gated `Channels` + `Property groups` to `layouts/staff/nav.ts`.
- **Coverage verification:** Confirmed all 51 expected pages exist at their exact `Inertia::render(...)` paths (0 missing).

## Shared files modified & Wave 3 integration risks

| Shared file                                     | Change                                                                                                                                               | Wave 3 conflict risk                                                                              |
| ----------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| `app/Http/Middleware/HandleInertiaRequests.php` | Added nullable `adminRequiresTwoFactor` on `admin.*` routes and `channels` flag inside existing single-query `propertyFeatures` load                 | Low–medium: additive keys only; easy merge if Wave 3 also adds shared props                       |
| `resources/js/types/global.d.ts`                | Added `adminRequiresTwoFactor?: boolean                                                                                                              | null`and`propertyFeatures.channels?: boolean`                                                     | Low: additive optional fields |
| `resources/js/layouts/staff/staff-layout.tsx`   | Wrapped `layout.children` with persistent read-only support-session banner + End Support Access button; filtered nav items by optional `feature` key | Low–medium: additive wrapper and filter predicate                                                 |
| `resources/js/layouts/staff/nav.ts`             | Added `Property groups` (no-property state) and feature-gated `Channels` (`channel.view`)                                                            | Medium: Wave 3 adds Staff Reports, Night Audit, Finance and City Ledger entries to the same array |

The integration preserves the Wave 3 sidebar and shares the statement table between the company portal and city ledger.

## Backend changes

1. `app/Http/Middleware/HandleInertiaRequests.php` — Share nullable `adminRequiresTwoFactor` on `admin.*` routes (regression tested in `tests/Feature/Platform/AdminTwoFactorTest.php`) and `channels` in `propertyFeatures` (zero extra queries; verified by `RegistrationTermsTest`).
2. `app/Services/Property/AdminPropertyFeatures.php`, `app/Http/Controllers/Property/AdminPropertyController.php`, `app/Http/Controllers/Staff/AdminPropertyGroupController.php` — Expose property feature flags, active partner list and unassigned properties for admin property/group screens (tested in `AdminPropertyTest` and `PropertyGroupAccessTest`).

## Executor verification before audit

- `npm run check`: passed (0 warnings/errors across 368 files)
- `npm run types:check`: passed (`tsc --noEmit`, 0 errors)
- `npm run build`: passed (production assets built cleanly)
- `composer lint:check`: passed (3,404 files)
- `vendor/bin/phpstan analyse --memory-limit=1G`: passed (0 errors)
- Isolated PostgreSQL (`roommah_wave4_testing`, `APP_ENV=testing`):
    - `tests/Arch`: 9 passed
    - `tests/Feature/Platform`: 31 passed (345 assertions)
    - `tests/Feature/Property/AdminPropertyTest.php`: 7 passed (94 assertions)
    - `tests/Feature/Staff/PropertyGroupAccessTest.php`: 3 passed (39 assertions)
    - `tests/Feature/Onboarding`: passed
    - `tests/Feature/Portal`: 33 passed (203 assertions)
    - `tests/Feature/Group`: 3 passed (133 assertions)
    - `tests/Feature/Registration/RegistrationTermsTest.php`: 16 passed (135 assertions)
    - `tests/Feature/Channels`: 54 passed (441 assertions)
    - `tests/Feature/Commissions`: 28 passed (216 assertions)
    - `tests/Feature/Owners`: 206 passed (1,117 assertions)
- Full test suite and `composer audit`: deferred to PR CI per `docs/parallel-workflow.md`.

## Pre-Opus audit

Reviewed the executor's draft at `d3211b8`. The fixes include `main` at `d7ad273`. The tested application tree is `9200742`. The owner authorized updating the draft branch only. PR #11 remains open for independent review.

### Findings and behavior changes

- In `resources/js/pages/admin/settings/commissions.tsx` and `admin/properties/commissions.tsx`, opening either page raised an error reading index 0. Both now use `commissionServices`, with `commissionRates` or `commissionHistory` as appropriate. The property page reads the actual rate and period.
- A booking with a commission crashed `admin/commissions/index.tsx` when it tried to format a missing amount. Booking rows and totals now use `commissions.booking_engine` and `commissions.channel_manager`. A test booking displayed MYR 123.40 with MYR 12.34 commission.
- Opening a voucher on the local HTTP site failed when the browser lacked `crypto.randomUUID`. Laravel now supplies the adjustment key. The detail page shows currency, calendar dates and pagination. Issued vouchers use the approved currency. The approval snapshot stays on the server.
- The wizard showed “undefined of undefined” and marked unfinished setup ready. It now uses `requiredDone` and `requiredTotal`, as does the admin review. The quick-add request returned 422 because base occupancy was missing. A two-adult room now saves with an optional print label. Companies and room revenue have setup links.
- In Group Reports and Forecast, loading the deferred response raised an error reading `map`. Both use `currencyTotals`. Forecast sends `start_month` and `months` and shows monthly figures. Property reports can advance past 50 rows. The dashboard reads `figures` and nested alerts. Bookings show `roomTotal`.
- The booking form lists room names from property-scoped `ratePlans[].room_types`. It prevents edits to the stay during pricing and invalidates the quote after an edit. The statement page now shares the back-office entry table and shows the selected period's opening and closing balances.
- Merged navigation keeps the support banner, channel flag, permissions and back-office availability checks. Forecast remains accessible from owner statements only when enabled. Authenticated pages use one main landmark. Active partners and unassigned properties load through directory services.

### Verification

- Chromium rendered all 51 new pages. The 56 test responses include five wizard steps and the linked company directory. At 1366 px light and 390 px dark each response had one heading, no document overflow and no page errors. Deferred data came from the test kernel. The connection and mapping pages used fake Channex responses.
- Checked the disabled go-live button, Companies link, quick-add payload and server redirect, three-month forecast request, voucher currency and simulated booking quote followed by an edit. Compared TypeScript prop names to populated responses. The check covers the samples exercised, including the first row of populated collections.
- The first serial run passed 170 tests and two concurrency tests refused the database suffix. The isolated parallel runner supplied the required test suffix and both passed. Focused reruns passed 134 tests with 1,364 assertions and 27 tests with 311 assertions. The final voucher date and snapshot changes passed six tests with 94 assertions. New room-name, currency, adjustment-key and date assertions failed before their fixes.
- Pint, PHPStan, Composer audit, TypeScript, production build, npm check and Composer lint passed. Vite warned about chunk size and optional font optimization. The full suite runs on the current PR revision in CI.
- No migration, package, price, tax, ledger calculation or provider change. Browser tests used production assets and test responses from a rolled-back PostgreSQL transaction. Live providers, real payments, all write paths, all permission combinations, other browsers and screen readers remain outside this walkthrough. Some pages still combine large forms and tables, especially channel management and company statements.

## Independent audit

**Verdict: PASS** after the fixes below. Reviewed all 86 changed files at `c6e6f23` against their controllers, requests, data classes and middleware, and the channel mapping page against estatell.

### Blocked, now fixed

- **OTA mapping could send the wrong price.** In `admin/properties/channels/map.tsx`, an OTA rate with no guest count ("Any") was saved with one guest. A plan sold per person was then mapped to its one-guest price. It now takes the plan's top occupancy, as estatell does. The page also offers only plans the server accepts for that guest count, keeps exactly one primary line for each OTA room and rate, and shows the Primary column only when the OTA uses it. The rules are in `features/channels/mapping-lines.ts`.

### Other fixes

- A refused save no longer clears the form: new property, partner invitation, property group create and rename, OTA channel create and edit, commission rate, onboarding room type. The reason stays next to the form.
- Company booking page: the deposit schedule from the server was never shown. It now uses the same block as the staff reservation page (`components/app/payment-schedule.tsx`).
- Company booking form: after a refusal such as "The price changed", the old quote stayed ready to confirm. It is now cleared. Errors on the room line are shown.
- Company statements: an accepted payment slip was shown as a warning. The file field now clears after an upload.
- Support sessions saw menu links to Channels and Rate calendar, which answer 403. Both are hidden. The Rate calendar link was already on `main`. The onboarding wizard no longer offers support staff actions the server refuses.
- A property whose partner is suspended was shown as having no partner, so saving would have removed the partner.
- Commission and payout dates started from the UTC date, which is yesterday in Malaysia before 08:00. They now use Malaysian time, like the server.
- Owner bookings, group reservations and group property reports hid range errors. They now use the shared `QueryForm`. The commission filters match the address after a reload and show their errors.
- Owner calendar: owner stays were labelled as maintenance, and the month buttons could lead to a 404.

### Verification

- `npm run check`, `npm run types:check`, `npm run build` and `composer lint:check` passed.
- Focused tests on the isolated database passed: Channels 54, Portal 33, Owners 206, Group 3, Commissions 30, Onboarding 14, Platform 31, property groups 3, admin properties 7.
- The mapping rules passed a one-off script. The repository has no JavaScript test runner, so no permanent test covers them.
- Thirteen of the changed pages rendered on the server with sample props and no errors.

### Open, not blocking

- The company booking form books one room without children. The server accepts up to 20 lines and child ages.
- Group property reports do not show the server's totals row, and the group forecast does not show the prior year.
- Commission voucher and partner actions show no success message, because the server sends none.

### Not checked

The changed pages were not clicked through in a browser after these fixes. Live Channex, real payments, screen readers and every permission combination were also not checked.
