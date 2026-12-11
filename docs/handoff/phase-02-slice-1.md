# Phase 02 slice 1: Property core

## Built

- Installed `spatie/laravel-activitylog` (`^5.1`) and `spatie/laravel-medialibrary` (`^11.23`), configured `config/activitylog.php` (with sensitive attribute exclusions and custom `App\Models\Platform\Activity` model) and `config/media-library.php` (private `local` disk by default, allowed extensions, no conversions yet).
- Added clean create migrations for `property_code_counters`, `properties`, `property_settings`, `property_age_groups`, `property_licences`, `activity_log` (with nullable indexed `property_id`), and `media`.
- Added `PropertyStatus` (`Onboarding`, `Live`, `Suspended`), `PropertyType`, `Locale`, and `WeekendNights` enums.
- Added `Property`, `PropertySetting`, `PropertyAgeGroup`, `PropertyLicence`, and `Activity` models with factories and enforced morph map aliases in `AppServiceProvider`.
- Added `IssuePropertyCode` (`RH` prefix from 1101, replacing `RM` in D-015), `CreateProperty`, `SeedPropertyDefaults`, `SeedAgeGroups`, `SuspendProperty`, `ReactivateProperty`, `UpdatePropertyProfile`, `SavePropertyBusiness`, `UpdatePropertySettings`, `SaveAgeGroups`, `UploadPropertyLogo`, `RemovePropertyLogo`, `UploadPropertyPhotos`, `ReorderPropertyPhotos`, and `RemovePropertyPhoto` actions.
- Added `PropertyDirectory` (using `App\Support\SearchPattern` for SEC-15), `SettingsLock`, and `PropertyMediaValidator` (verifies real image content via `finfo` + `getimagesize`, refuses SVG and spoofed files, limits size and count).
- Added admin property routes in `routes/admin.php` (in `Property` controllers to respect Platform L1 module boundary), keeping `admin.2fa` on all write routes, plus private media streaming routes.
- Updated `UpdatePlatformSettings` to record activity log entries (`platform.settings.updated`).

## Ported from estatell

| estatell file                                     | Roommah file                                      | Change                                                                                                                                       |
| ------------------------------------------------- | ------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Actions/Property/IssuePropertyCode.php`      | `app/Actions/Property/IssuePropertyCode.php`      | Prefix changed from `ES` to `RH` (D-015).                                                                                                    |
| `app/Actions/Platform/SuspendProperty.php`        | `app/Actions/Property/SuspendProperty.php`        | Moved to `Property` module (Platform is L1); throws `ActionRefused`; sets `activity_log.property_id`.                                        |
| `app/Actions/Platform/ReactivateProperty.php`     | `app/Actions/Property/ReactivateProperty.php`     | Moved to `Property` module; throws `ActionRefused`; sets `activity_log.property_id`.                                                         |
| `app/Actions/Property/UpdatePropertyProfile.php`  | `app/Actions/Property/UpdatePropertyProfile.php`  | Enforces `country_code` lock once Live via `SettingsLock`; sets `activity_log.property_id`.                                                  |
| `app/Actions/Property/SavePropertyBusiness.php`   | `app/Actions/Property/SavePropertyBusiness.php`   | Throws `ActionRefused` on foreign licence IDs; sets `activity_log.property_id`.                                                              |
| `app/Actions/Property/UpdatePropertySettings.php` | `app/Actions/Property/UpdatePropertySettings.php` | Enforces `currency` and `time_zone` lock once Live; transactional with row lock and activity log.                                            |
| `app/Actions/Property/SaveAgeGroups.php`          | `app/Actions/Property/SaveAgeGroups.php`          | Dropped rate-plan and charge-item child-price sync (those modules arrive in later phases); throws `ActionRefused`.                           |
| `app/Actions/Property/SeedAgeGroups.php`          | `app/Actions/Property/SeedAgeGroups.php`          | Kept idempotent Infant (0-3) / Child (4-11) seeding under row lock.                                                                          |
| `app/Actions/Property/UploadPropertyLogo.php`     | `app/Actions/Property/UploadPropertyLogo.php`     | Added `PropertyMediaValidator` real-content check, SVG refusal, and UUID filenames on private disk.                                          |
| `app/Actions/Property/RemovePropertyLogo.php`     | `app/Actions/Property/RemovePropertyLogo.php`     | Sets `activity_log.property_id`.                                                                                                             |
| `app/Actions/Property/UploadPropertyPhotos.php`   | `app/Actions/Property/UploadPropertyPhotos.php`   | Added `PropertyMediaValidator` real-content check, SVG refusal, private disk storage, `ActionRefused` on limit.                              |
| `app/Actions/Property/ReorderPropertyPhotos.php`  | `app/Actions/Property/ReorderPropertyPhotos.php`  | Throws `ActionRefused` on mismatched photo IDs; sets `activity_log.property_id`.                                                             |
| `app/Actions/Property/RemovePropertyPhoto.php`    | `app/Actions/Property/RemovePropertyPhoto.php`    | Throws `ActionRefused` (404) on foreign photo ID; sets `activity_log.property_id`.                                                           |
| `app/Services/Platform/PropertyDirectory.php`     | `app/Services/Property/PropertyDirectory.php`     | Moved to `Property` module; replaced `spatie/laravel-query-builder` with allowlisted filters/sorts and `SearchPattern::contains()` (SEC-15). |
| `app/Services/Property/SettingsLock.php`          | `app/Services/Property/SettingsLock.php`          | Simplified to lock core settings once Live (no onboarding wizard progress or go-live requests yet).                                          |

## Left out

- Partners (`partner_id`, partner prefixes, `MovePropertyToPartner`) — out of scope for this phase.
- `PendingApproval` status and go-live approval workflow — arrives in phase 20.
- `property_settings` columns for later phases (`audit_time`, `auto_audit_enabled`, `missed_arrival_policy`, `overdue_departure_policy`, `registration_card_*`, `id_document_retention_days`, `security_deposit_amount`, `migration_window_days`, `allow_support_money_corrections`, POS/concierge/AI columns).
- Media conversions (`thumb`, `web`) — deferred; no conversions registered yet.
- Staff `/p/{code}` settings, details, photos, and age-group routes — added in slice 2 once property access middleware exists.
- Owner creation/invitation during admin property creation — added in slice 3 once staff memberships and invitations exist.

## Fixed while porting

| ID or new | Problem                                                                                                        | Fix                                                                                                                                                                                                                               | Test                                                                                                                    |
| --------- | -------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| SEC-15    | estatell `PropertyDirectory` interpolated `%{$search}%` directly into `whereLike`, allowing wildcard injection | Escaped search terms through `App\Support\SearchPattern::contains()`                                                                                                                                                              | `tests/Feature/Property/AdminPropertyTest.php` (`admin property directory search escapes wildcards literally (SEC-15)`) |
| New       | Media uploads in estatell relied on extension/client MIME and stored photos on a public disk                   | Added `PropertyMediaValidator` checking real content with `finfo` + `getimagesize`, refusing SVG and spoofed files, using UUID filenames on private disk, served via access-checked routes with `X-Content-Type-Options: nosniff` | `tests/Feature/Property/PropertyMediaTest.php`                                                                          |
| New       | `activity_log` in estatell stored `property_id` inside JSON `properties` instead of an indexed column          | Added nullable indexed `property_id` FK column on `activity_log` and custom `Activity` model                                                                                                                                      | `tests/Feature/Property/AdminPropertyTest.php`                                                                          |

## Behavior changes

- Property code prefix is `RH` (from 1101) instead of `ES` or `RM` (recorded as D-015 in `docs/decisions.md`).
- Property statuses are `Onboarding`, `Live`, and `Suspended` (no `PendingApproval` yet).
- Property photos are stored privately and served through access-checked routes rather than a public disk.
- Admin property list uses query params `search`, `status`, `type`, `sort` instead of `spatie/laravel-query-builder`'s `filter[...]` syntax.

## Frontend contract

| Method and URL                                    | Route name                     | Page component           | Props (Data class)                                                                                                                                                                                                                   | Permission          |
| ------------------------------------------------- | ------------------------------ | ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------- |
| `GET /admin/properties`                           | `admin.properties.index`       | `admin/properties/index` | `properties` (paginated `AdminPropertyRowData`), `filters`, `statuses`, `types`                                                                                                                                                      | `auth`, `can:admin` |
| `GET /admin/properties/{property}`                | `admin.properties.show`        | `admin/properties/show`  | `property` (`AdminPropertyDetailData`), `settings` (`PropertySettingData\|null`), `ageGroups` (`PropertyAgeGroupData[]`), `licences` (`PropertyLicenceData[]`), `logo` (`PropertyMediaData\|null`), `photos` (`PropertyMediaData[]`) | `auth`, `can:admin` |
| `GET /admin/properties/{property}/logo`           | `admin.properties.logo`        | (binary stream)          | —                                                                                                                                                                                                                                    | `auth`, `can:admin` |
| `GET /admin/properties/{property}/photos/{media}` | `admin.properties.photos.show` | (binary stream)          | —                                                                                                                                                                                                                                    | `auth`, `can:admin` |

| Form route                                                                     | Fields and rules                                                                                                                 | On success                                             | On refusal                                                    |
| ------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------ | ------------------------------------------------------------- |
| `POST /admin/properties` (`admin.properties.store`)                            | `name` (required, string, max 150), `type` (required, `PropertyType`), `country_code` (sometimes, string, 2 alpha, default `MY`) | Redirect to `admin.properties.show` with success toast | Validation errors (422) or `admin.2fa` redirect/403           |
| `POST /admin/properties/{property}/suspend` (`admin.properties.suspend`)       | none                                                                                                                             | Redirect to `admin.properties.show` with success toast | `ActionRefused` (`property_already_suspended`) or `admin.2fa` |
| `POST /admin/properties/{property}/reactivate` (`admin.properties.reactivate`) | none                                                                                                                             | Redirect to `admin.properties.show` with success toast | `ActionRefused` (`property_not_suspended`) or `admin.2fa`     |

## Results

```text
npm run check:fix -> pass: Formatting completed for checked files; 0 warnings/errors in 65 files
npm run check -> pass: All 115 files are correctly formatted; 0 warnings/errors
npm run types:check -> pass (tsc --noEmit)
pint -> passed
phpstan -> passed (0 errors)
pest -> passed (110 tests, 110 passed, 635 assertions)
composer audit -> No security vulnerability advisories found.
```

## Open

- None. Staff `/p/{code}` routes for settings, profile, business details, logo, photos, and age groups follow in slice 2.
