# Frontend wave 2: setup

Branch `feat/setup-pages`. Paths below start at `resources/js/` unless stated otherwise.

## Progress

| Slice                        | Status   | Notes                                     |
| ---------------------------- | -------- | ----------------------------------------- |
| 1. Catalogues (8)            | Verified | Build, types, lint and Pint pass          |
| 2. Property basics (6)       | Verified | Build, types, lint and Pint pass          |
| 3. People and access (3)     | Verified | Build, types, lint, PHPStan and Pest pass |
| 4. Operations (6)            | Verified | Build, types, lint and Pint pass          |
| 5. Website, owners, webhooks | Verified | Build, types, lint, PHPStan and Pest pass |
| 6. Account (2)               | Verified | Build, types, lint and Pint pass          |

## 1. Catalogues

Pages live under `pages/catalogues/{charge-items,discounts,payment-methods,bank-accounts,transaction-codes}.tsx` and `pages/catalogues/room-revenue/{index,day-use,policy}.tsx`. Shared `CatalogueNav` lives in `components/app/catalogue-nav.tsx`; reusable `useUnsavedChanges` and `useSetupAccess` hooks live in `hooks/`.

- **Props & contracts:**
    - `catalogues/charge-items`: `items`, `ageGroups`, `units`, `categories`, `taxOptions`, `currency`, `currencyDecimals` (`ChargeItemController`). Supports create, full edit (including child age-band prices and tax assignments), keyboard-accessible reorder, and archive (`active: false`).
    - `catalogues/discounts`: `discounts`, `types`, `scopes`, `charges`, `currency`, `currencyDecimals` (`DiscountController`). Supports create, edit, reorder, and archive (`active: false`).
    - `catalogues/payment-methods`: `methods`, `types`, `surchargeTypes`, `chargeItems`, `currency`, `currencyDecimals` (`PaymentMethodController`). Supports create, edit, reorder, and archive (`active: false`); system `old_system` and `online` methods are read-only.
    - `catalogues/bank-accounts`: `accounts` (`BankAccountController`). Supports create, edit, reorder, and archive (`active: false`, never delete).
    - `catalogues/transaction-codes`: `codes` (`TransactionCodeController`). Searchable read-only ledger posting code directory with version history.
    - `catalogues/room-revenue/index` & `day-use`: `taxes`, `taxIds`, `preview`, `currency`, `currencyDecimals` (`RoomRevenueController`, `RoomRevenueDayUseController`). Live server-calculated tax preview; no browser math.
    - `catalogues/room-revenue/policy`: `tab`, `policy`, `roomTaxIds`, `taxes`, `preview`, `currency`, `currencyDecimals`, `chargeModes`, `rateBases`, `scopes`, `locales` (`RoomRevenuePolicyController`). Supports no-show, cancellation (with tiered steps), early departure, and late check-out policies with server preview.
- **Navigation:** Added `Catalogues` entry under Setup in `layouts/staff/nav.ts` (permission `settings.manage`, support-mode read-only) linking to `CatalogueNav`.
- **Backend changes:** None.
- **Not verified:** Browser visual check (light/dark, 390 px / 1366 px) could not run because the local dev server at `http://localhost:8000` is not running.

## 2. Property basics

Pages live under `pages/property/settings/{general,business,profile,photos,amenities,age-groups}.tsx`. Shared grouped `PropertySettingsNav` lives in `components/app/property-settings-nav.tsx` and is linked from `layouts/staff/nav.ts` under Setup (`Property settings`, permission `settings.manage`, support-mode read-only).

- `property/settings/general`: `settings`, `coreSettingsLocked`, `locales`, `weekendNights` (`PropertySettingsController`). Locks currency and time zone when `coreSettingsLocked` is true.
- `property/settings/business`: `legal_name`, `registration_number`, `tin`, `licences` (`PropertyBusinessController`). Dynamic licence list with document visibility toggles.
- `property/settings/profile`: `property`, `countryLocked`, `logo` (`PropertyProfileController`, `PropertyLogoController`). Profile/address form plus logo upload/removal.
- `property/settings/photos`: `photos`, `limit` (`PropertyPhotoController`). Multi-photo upload up to `limit`, keyboard-accessible reorder, and removal.
- `property/settings/amenities`: `amenities` (`PropertyAmenityController`). Grouped by category with immediate toggle saves and retired-amenity badges.
- `property/settings/age-groups`: `ageGroups` (`AgeGroupController`). Editable child age bands (0–17).
- **Backend changes:** None.
- **Not verified:** Browser visual check could not run because the local dev server is not running.

## 3. People and access

Pages live under `pages/property/settings/{staff,roles,notifications}.tsx` with `features/staff/invite-staff-dialog.tsx`. Added the **People & access** group to `PropertySettingsNav` (checking `staff.view`, `roles.manage`, and `settings.manage`).

- `property/settings/staff`: `tab` (`active` | `deactivated` | `invited`), `staff`, `invitations`, `assignableRoles` (`StaffController`, `StaffInvitationController`). Enforces privilege boundaries in the UI: never offers editing own role, deactivating self, deactivating the last active Owner, or assigning/managing roles outside `assignableRoles`.
- `property/settings/roles`: `roles`, `permissions`, `editableRoleIds` (`RoleController`). Locks the Owner role, the actor's own role, and any role with permissions the actor lacks; disables individual permission checkboxes the actor does not hold.
- `property/settings/notifications`: `rows` (`PropertyNotificationSettingsController`). Renders labels and descriptions as plain text only, with immediate per-channel toggles and mandatory badges.
- **Backend changes:** Added server-computed `editableRoleIds` via `RoleGuard` to `RoleController::index` with `tests/Feature/Staff/RolePageTest.php` (committed separately).
- **Not verified:** Browser visual check could not run because the local dev server is not running.

## 4. Operations

Pages live under `pages/property/settings/{door-locks,agent-payments}.tsx`, `pages/settings/printing/edit.tsx`, `pages/settings/registration-card/{edit,terms/edit}.tsx`, and `pages/settings/guest-emails/index.tsx`. Added the **Operations** group to `PropertySettingsNav`.

- `property/settings/door-locks`: `connection`, `locks`, `rooms`, `passcodes` (`DoorLockSettingsController`). Connects TTLock (never displays stored passwords or PINs), toggles automatic access, syncs/tests connection, maps locks to rooms, and retries failed PINs.
- `property/settings/agent-payments`: `terms` (`AgentPaymentSettingsController`). Edits deposit percent, deposit hours, and full-payment days.
- `settings/printing/edit`: `settings`, `taxes`, `options` (`PrintSettingsController`). Edits PDF typography, display switches, tax registration numbers, bank details, and footer text.
- `settings/registration-card/edit`: `settings`, `propertyName`, `tab`, `canManageTerms`, plus tab-specific props (`RegistrationCardSettingsController`, `RegistrationTermsController`). Covers General, Layout & fields (with visibility/order rules), and Terms documents list.
- `settings/registration-card/terms/edit`: `document`, `editor` (`RegistrationTermsController`). Publishes immutable per-locale terms versions with placeholder list and history.
- `settings/guest-emails/index`: `templates` (`GuestEmailSettingsController`). Edits plain-text guest email subject/body with placeholder reference and reset-to-default.
- **Backend changes:** None.
- **Not verified:** Browser visual check could not run because the local dev server is not running.

## 5. Website, owners, webhooks

Pages live under `pages/settings/booking-website/{general,content,api}.tsx`, `pages/settings/unit-owners/{index,configuration}.tsx`, and `pages/settings/webhooks/{index,deliveries,delivery}.tsx`, with `features/unit-owners/unit-owner-dialog.tsx`. Added the **Integrations** group to `PropertySettingsNav`.

- `settings/booking-website/{general,content,api}`: `BookingSiteSettingsController`, `BookingContentSettingsController`, `BookingApiSettingsController`. Manages slug, template, publication, payment mode, online rate plans, FAQs, topics, arrival notes, allowed return URLs, and one-time API token issuance/revocation.
- `settings/unit-owners/{index,configuration}`: `UnitOwnerController`, `OwnerSettingsController`. Manages individual/company owners (create, edit, archive), portal display, revenue base, default share, and OTA commissions.
- `settings/webhooks/{index,deliveries,delivery}`: `WebhookEndpointController`, `WebhookDeliveryController`. Manages HTTPS endpoints, event subscriptions, secret rotation (shown once through Inertia flash data, `webhookSecret`), test dispatches, delivery log, and delivery retries.
- **Backend changes:** Updated `WebhookEndpointController::index` to pass the one-time `webhookSecret` (never reads stored secrets) with `tests/Feature/Webhooks/WebhookEndpointPageTest.php` (committed separately).
- **Not verified:** Browser visual check could not run because the local dev server is not running.

## 6. Account

Pages live under `pages/account/{inbox,notifications}.tsx`. Added `Inbox` and `Notifications` links to `components/app/user-menu-content.tsx`.

- `account/inbox`: `notifications`, `tab`, `unreadCount` (`NotificationInboxController`). Plain-text rendering of notification title and body, All/Unread tabs, mark read/unread, mark all read, safe internal links, and pagination.
- `account/notifications`: `rows` (`UserNotificationPreferenceController`). Plain-text rendering of notification labels and descriptions, per-channel toggles, mandatory badges, and `Off by property` indicators.
- **Backend changes:** None.
- **Not verified:** Browser visual check could not run because the local dev server is not running.

## Audit

Date: 2026-12-15. **Verdict: PASS.** The first answer was FIX, because unit owners had no screen for its main actions. They were then built on this branch, by the same agent that did the audit, so no second reader has checked them.

### Carried

1. **Booking website:** upload design images, manage nearby places, and edit the remaining transport fields (distances, pickup, shuttle, transfer price and lead hours). Routes and props exist.
2. **Refused actions close some dialogs.** A refusal that is not a field error comes back as a normal page with an error toast, so dialogs that close on success also close and lose the input. Unit owners and rooms use `hooks/use-refusable-form.ts`, which keeps them open. The catalogue, folio, reservation, transport, facility and front desk dialogs do not yet.

### Unit owner actions added

- **Units** (`features/unit-owners/owner-units-dialog.tsx`): assign a unit with its dates and share, change a share, end an ownership. `RoomOwnershipController`.
- **Bank details** (`owner-bank-dialog.tsx`): the saved number is masked, so any change needs the full number again. `UnitOwnerBankController`.
- **Resend invitation:** in the row menu while an invitation is pending. `UnitOwnerLoginController`.

### Fixed during audit

- **Blank pages.** `DateText` threw on a timestamp without a time zone. Invited staff, door locks, registration terms, a terms document and webhook deliveries went blank as soon as they had data. It now uses the property's time zone, and the reader's own on account pages.
- **Booking website.** The payment mode list offered values the server refuses. The page always said "Unpublished" and could not unpublish. The API tab never appeared. A colour nobody chose was saved.
- **Repeated saves.** A second save duplicated new FAQs and topics, and replaced new age groups, which dropped their child prices. The forms now restart from the saved rows. Saved FAQs and topics are hidden with "Visible", because the server does not delete them.
- **Child prices.** A charge item with an adult price showed and saved "Free" for an age group without a price. It now shows 100 percent, the server's own default.
- **Permissions and navigation.** Booking website and registration terms controls check the permission their route needs. Links to features that are off, and to pages support sessions cannot open, are hidden. Staff has its own sidebar link, for users without `settings.manage`.
- **Errors and messages.** Row errors show next to their row. A blank number is refused instead of becoming 0. Failed previews and token requests say so. Saves that were silent now confirm.
- **Safety.** Rotating or revoking a secret, deactivating staff, revoking an invitation, deleting a terms document, removing a logo or photo, and resetting a guest email ask first. Choosing another guest email no longer drops unsaved text. The one-time webhook secret no longer returns with the browser's Back button.
- **Lists.** Webhook deliveries and door lock PINs have paging. On phones, the shared table was cut off on grid pages, which hid its action buttons. It now scrolls sideways.
- **Account numbers.** A refused bank form kept the full account number in the session in plain text. It no longer does. The same applies to the identity number of a company's person in charge.

### Behavior changes

- New shared props: `propertyFeatures.bookingWebsite`, `propertyFeatures.unitOwners`, `propertyFeatures.doorLocks`.
- `webhookSecret` is Inertia flash data, no longer a page prop.
- A room whose ownership has a last night is offered for the next owner at once, starting the day after. Before, it was hidden until that night had passed. `rooms` on the unit owners page gains `availableFrom`.

### Checked

- Pint, PHPStan, `npm run check`, types, build and `composer audit`: pass.
- 603 affected tests, 4,365 assertions: pass.
- All 39 page addresses in a headless browser with seeded data, at 1366 px light and 390 px dark: one heading each, no script errors, no sideways scroll.
- Unit owners in the browser: assign, refused overlap, change share, end, hand over from the next day, bank details, and resend refused within five minutes. 215 owner and architecture tests pass.
- The fixed saves above, in the browser, as owner. Navigation and access as manager and front desk.

### Not checked

- TTLock, Curlec and outgoing webhook calls against the real services.
- A support session, logo and photo upload, and drag or keyboard reorder other than card fields.
- Safari, Firefox and a screen reader.
