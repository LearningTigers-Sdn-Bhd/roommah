# Phase 02 slice 2: Access and permissions

## Built

- Installed `spatie/laravel-permission` (`^8.6`) in teams mode (`team_foreign_key => 'property_id'`), added `property_memberships` and permission/role tables with partial unique index `(property_id, default_role) WHERE default_role IS NOT NULL`.
- Added `PermissionEnum` (`settings.manage`, `staff.view`, `staff.manage`, `roles.manage`) and `DefaultRoleEnum` (`Owner`, `Manager`, `FrontDesk`, `Housekeeping`, `Finance`), with Owner always holding every permission.
- Added `Role` and `PropertyMembership` models, `PropertyMembershipFactory`, and morph map aliases (`role`, `property_membership`).
- Added `SyncPermissions`, `SeedDefaultRoles`, `AssignOwnerRole`, `CreateRole`, `UpdateRolePermissions`, and the idempotent `permissions:sync` Artisan command (grants defaults only for newly created permissions).
- Wired `PropertyCreated` event -> discovered `SeedPropertyRoles` listener so `Property` never depends on `Staff` (preserving one-way `Staff -> Property` module direction).
- Added `StaffProperties` and `RoleGuard` services enforcing server-side privilege-escalation rules: nobody may edit their own role, nobody may assign a role or grant a permission they lack, and only an Owner may assign Owner.
- Added `EnsurePropertyAccess` and `EnsurePropertyIsLive` middleware with Laravel priority order: `auth` -> bindings -> `property.access` (404) -> `property.live` -> `can:` (403). Clears loaded roles/permissions and sets the permission team on every `/p/{code}` request. Suspended and not-live properties each render their own page (403 for JSON, no self-redirect loop). Platform admins get 404 on `/p/`.
- Configured Pennant scope to resolve from the `{property}` route parameter in `AppServiceProvider` (no feature classes added).
- Updated `HandleInertiaRequests` to keep `auth.user` at its 5 fields and share `currentProperty` (`CurrentPropertyData`), `propertyPermissions` (`PropertyPermissionsData`), and `accessibleProperties` (`PropertySummaryData[]`).
- Added `/p/{property:code}` staff routes for status pages (`suspended`, `not-live`, `dashboard`), property logo, property settings (`profile`, `business`, `general`, `age-groups`, `logo`, `photos`), and role management (`settings/roles`).

## Ported from estatell

| estatell file                                  | Roommah file                                   | Change                                                                                                                                                                                     |
| ---------------------------------------------- | ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `app/Http/Middleware/EnsurePropertyAccess.php` | `app/Http/Middleware/EnsurePropertyAccess.php` | Dropped impersonation/view-as (phase 20) and `users.last_property_id`; returns 403 for JSON on suspended properties; redirects non-suspended from suspended page to dashboard or not-live. |
| `app/Http/Middleware/EnsurePropertyIsLive.php` | `app/Http/Middleware/EnsurePropertyIsLive.php` | Simplified to redirect to `property.not-live` (403 for JSON); no onboarding wizard yet.                                                                                                    |
| `app/Actions/Staff/SyncPermissions.php`        | `app/Actions/Staff/SyncPermissions.php`        | Scoped to `web` guard, uses `syncWithoutDetaching`, returns created count for `permissions:sync`.                                                                                          |
| `app/Actions/Staff/SeedDefaultRoles.php`       | `app/Actions/Staff/SeedDefaultRoles.php`       | Calls `SyncPermissions` first so permissions always exist before attaching.                                                                                                                |
| `app/Actions/Staff/AssignOwnerRole.php`        | `app/Actions/Staff/AssignOwnerRole.php`        | Clears `roles` and `permissions` relations on both entry and exit of team switch.                                                                                                          |
| `app/Actions/Staff/CreateRole.php`             | `app/Actions/Staff/CreateRole.php`             | Added case-insensitive uniqueness check under property lock; throws `ActionRefused`; sets `activity_log.property_id`.                                                                      |
| `app/Actions/Staff/UpdateRolePermissions.php`  | `app/Actions/Staff/UpdateRolePermissions.php`  | Added `RoleGuard` server checks (refuses Owner edits, own-role edits, and permission escalation with 403 `ActionRefused`).                                                                 |
| `app/Services/Staff/AssignableRoles.php`       | `app/Services/Staff/RoleGuard.php`             | Expanded to enforce own-role and missing-permission checks across all role assignments and edits.                                                                                          |

## Left out

- Platform admin view-as / impersonation on `/p/` — arrives in phase 20.
- Onboarding wizard step routing in `EnsurePropertyIsLive` — replaced by `property.not-live` until onboarding phase.
- `users.last_property_id` and `users.last_property_group_id` — not needed yet.
- Future module permissions beyond `settings.manage`, `staff.view`, `staff.manage`, `roles.manage`.

## Fixed while porting

| ID or new | Problem                                                                                                                                      | Fix                                                                                                                         | Test                                                                                                                                   |
| --------- | -------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| New       | estatell `UpdateRolePermissions` and `AssignableRoles` did not block editing your own role or granting/assigning permissions the actor lacks | Added `RoleGuard` enforced on server in `UpdateRolePermissions` and reusable across invites, role changes, and group access | `tests/Feature/Staff/RolePermissionsTest.php` (`nobody can edit the Owner role, edit their own role, or grant a permission they lack`) |
| New       | Suspended and not-live middleware returned HTML redirects to JSON requests in estatell                                                       | Return 403 JSON error when `$request->expectsJson()`                                                                        | `tests/Feature/Staff/PropertyAccessTest.php`                                                                                           |

## Behavior changes

- Not-live properties redirect live-only routes to `/p/{code}/not-live` instead of an onboarding wizard step.
- Platform admins receive 404 on `/p/{code}` (view-as arrives in phase 20).
- Attempting to edit the Owner role, edit your own role, or grant permissions you lack returns 403 `ActionRefused` instead of silently skipping.

## Frontend contract

| Method and URL                          | Route name                       | Page component                 | Props (Data class)                                                                          | Permission                         |
| --------------------------------------- | -------------------------------- | ------------------------------ | ------------------------------------------------------------------------------------------- | ---------------------------------- |
| `GET /p/{code}`                         | `property.dashboard`             | `property/dashboard`           | `property` (`CurrentPropertyData`)                                                          | `property.access`, `property.live` |
| `GET /p/{code}/suspended`               | `property.suspended`             | `property/suspended`           | `property` (`CurrentPropertyData`)                                                          | `property.access`                  |
| `GET /p/{code}/not-live`                | `property.not-live`              | `property/not-live`            | `property` (`CurrentPropertyData`)                                                          | `property.access`                  |
| `GET /p/{code}/logo`                    | `property.logo`                  | (binary stream)                | —                                                                                           | `property.access`                  |
| `GET /p/{code}/settings/profile`        | `property.settings.profile`      | `property/settings/profile`    | `property` (`AdminPropertyDetailData`), `countryLocked`, `logo` (`PropertyMediaData\|null`) | `settings.manage`                  |
| `GET /p/{code}/settings/business`       | `property.settings.business`     | `property/settings/business`   | `legal_name`, `registration_number`, `tin`, `licences` (`PropertyLicenceData[]`)            | `settings.manage`                  |
| `GET /p/{code}/settings/general`        | `property.settings.general`      | `property/settings/general`    | `settings` (`PropertySettingData`), `coreSettingsLocked`, `locales`, `weekendNights`        | `settings.manage`                  |
| `GET /p/{code}/settings/age-groups`     | `property.settings.age-groups`   | `property/settings/age-groups` | `ageGroups` (`PropertyAgeGroupData[]`)                                                      | `settings.manage`                  |
| `GET /p/{code}/settings/photos`         | `property.settings.photos.index` | `property/settings/photos`     | `photos` (`PropertyMediaData[]`), `limit`                                                   | `settings.manage`                  |
| `GET /p/{code}/settings/photos/{media}` | `property.settings.photos.show`  | (binary stream)                | —                                                                                           | `settings.manage`                  |
| `GET /p/{code}/settings/roles`          | `property.settings.roles.index`  | `property/settings/roles`      | `roles` (`RoleData[]`), `permissions` (`PermissionData[]`)                                  | `roles.manage`                     |

Shared Inertia props on every page: `auth.user` (`AuthUserData`, 5 fields), `currentProperty` (`CurrentPropertyData|null`), `propertyPermissions` (`PropertyPermissionsData|null`), `accessibleProperties` (`PropertySummaryData[]`).

| Form route                                                          | Fields and rules                                                                                                                                                               | On success                                | On refusal                                                                                               |
| ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| `PUT /p/{code}/settings/profile`                                    | `name` (req, max 150), `about` (max 3000), address/contact fields, `country_code` (2 alpha)                                                                                    | Redirect `property.settings.profile`      | 422 / `ActionRefused` (`country_locked_live`)                                                            |
| `PUT /p/{code}/settings/business`                                   | `legal_name`, `registration_number`, `tin`, `licences` (array, max 20)                                                                                                         | Redirect `property.settings.business`     | 422 / `ActionRefused` (`invalid_licence_id`)                                                             |
| `PUT /p/{code}/settings/general`                                    | `currency` (3 alpha), `time_zone`, `default_locale`, `check_in_time`, `check_out_time`, `arrival_grace_minutes`, `auto_assign_rooms`, `weekend_nights`, `allow_support_access` | Redirect `property.settings.general`      | 422 / `ActionRefused` (`currency_locked_live`, `time_zone_locked_live`)                                  |
| `PUT /p/{code}/settings/age-groups`                                 | `groups` (array, max 10: `id`, `label`, `max_age` 0..17)                                                                                                                       | Redirect `property.settings.age-groups`   | 422 / `ActionRefused`                                                                                    |
| `POST /p/{code}/settings/logo`, `DELETE …/logo`                     | `logo` (file, max 1024 KB, real PNG/JPEG)                                                                                                                                      | Redirect `property.settings.profile`      | 422 / `ActionRefused`                                                                                    |
| `POST /p/{code}/settings/photos`, `PUT …/order`, `DELETE …/{media}` | `photos` (array 1..20, max 5120 KB, PNG/JPEG/WebP); `order` (int[])                                                                                                            | Redirect `property.settings.photos.index` | 422 / `ActionRefused`                                                                                    |
| `POST /p/{code}/settings/roles`                                     | `name` (req, max 60)                                                                                                                                                           | Redirect `property.settings.roles.index`  | 422 / `ActionRefused` (`role_name_taken`)                                                                |
| `PUT /p/{code}/settings/roles`                                      | `roles` (`Record<roleId, PermissionEnum[]>`)                                                                                                                                   | Redirect `property.settings.roles.index`  | 422 / 403 `ActionRefused` (`owner_role_locked`, `cannot_edit_own_role`, `permission_escalation_refused`) |

## Results

```text
npm run check:fix -> pass: Formatting completed for checked files; 0 warnings/errors in 65 files
npm run check -> pass: All 116 files are correctly formatted; 0 warnings/errors
npm run types:check -> pass (tsc --noEmit)
pint -> passed
phpstan -> passed (0 errors)
pest -> passed (124 tests, 124 passed, 748 assertions)
composer audit -> No security vulnerability advisories found.
```

## Open

- None. Staff invitations, memberships management, and last-owner protection follow in slice 3.
