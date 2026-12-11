# Phase 01 slice 3: Platform admin

## Built

- Added `users.is_admin` (boolean, default `false`, indexed, never mass assignable) and `User::isPlatformAdmin()`.
- Defined the `admin` Gate in `AppServiceProvider` returning `Response::denyAsNotFound()` for non-admins so `/admin/*` answers 404 to non-admins.
- Replaced `HORIZON_ADMINS` with `is_admin` in `HorizonServiceProvider` and deleted the old `horizon.admins` config key and `.env` / `.env.example` variable.
- Added `config/platform.php`, `App\Services\Platform\AdminTwoFactor`, and `App\Http\Middleware\RequireAdminTwoFactor` (`admin.2fa` alias). Two-factor authentication for platform admin write actions is required by default and can ONLY be disabled in `local` (closes SEC-09).
- Platform admins get the emailed new-device code until they turn on two-factor (D-014).
- Platform admins cannot delete their own account from the profile page. Another admin removes them, so the last admin always stays.
- Added `App\Actions\Platform\InvitePlatformAdmin`, `RemovePlatformAdmin` (locks active admins in a transaction, refuses self-removal and removing the last active admin), `AdminDirectory`, `PlatformAdminData`, `AdminDashboardController`, `PlatformAdminController`, `InvitePlatformAdminRequest`, and `php artisan platform:create-admin {email} {--name=}` (never asks for, prints, or stores a password; emails a password reset link).
- Added single-row `platform_settings` table (CHECK `id = 1`, CHECK `media_disk IN ('local', 'r2')`), `App\Models\Platform\PlatformSetting`, `App\Enums\Platform\MediaDisk`, `App\Services\Platform\PlatformSettings` (cached raw attributes), `App\Actions\Platform\UpdatePlatformSettings`, `PlatformSettingsData`, `PlatformSettingsController`, and `UpdatePlatformSettingsRequest` (rejects unconfigured R2).
- Added `routes/admin.php` and regenerated `resources/js/types/generated.d.ts`.

## Ported from estatell

| estatell file                                     | Roommah file                                      | Change                                                                                                        |
| ------------------------------------------------- | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `app/Http/Middleware/RequireSupportTwoFactor.php` | `app/Http/Middleware/RequireAdminTwoFactor.php`   | Renamed for clarity; reads `AdminTwoFactor` service (on by default, only local may turn off; SEC-09)          |
| `app/Models/PlatformSetting.php`                  | `app/Models/Platform/PlatformSetting.php`         | Scoped to Phase 01 columns (`require_go_live_approval`, `media_disk`); later columns arrive with their phases |
| `app/Services/Platform/PlatformSettings.php`      | `app/Services/Platform/PlatformSettings.php`      | Moved to `Platform` module, `final` with strict types                                                         |
| `app/Actions/Platform/UpdatePlatformSettings.php` | `app/Actions/Platform/UpdatePlatformSettings.php` | Scoped to Phase 01 columns; activity log arrives in Phase 02 when `spatie/laravel-activitylog` is installed   |

## Left out

- `AdminSeeder` with `ADMIN_SEED_PASSWORD` env var: replaced by `platform:create-admin` console command that emails a password reset link (owner decision, SEC-01).
- Dorm strategy, AI experiment switches, and commissions tabs in `platform_settings`: wait for their phases.
- Partner impersonation (`view as`) and `partner` branch in two-factor middleware: wait for Phase 20.
- Activity log writes on platform settings updates: `spatie/laravel-activitylog` is installed in Phase 02.

## Fixed while porting

| ID or new | Problem                                                                     | Fix                                                                                                       | Test                                                 |
| --------- | --------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- |
| SEC-09    | Two-factor for platform admins was off unless `SUPPORT_REQUIRE_2FA` was set | Required by default via `AdminTwoFactor::isRequired()`; only `local` may turn it off                      | `tests/Feature/Platform/AdminTwoFactorTest.php`      |
| new       | `AdminSeeder` relied on a static password in `.env`                         | Added `platform:create-admin` command that creates a random 64-char hash and emails a password reset link | `tests/Feature/Platform/PlatformAdminAccessTest.php` |
| new       | `HORIZON_ADMINS` temporary email allowlist from Phase 00 (D-013)            | Replaced with `User::isPlatformAdmin()` and removed `horizon.admins` / `HORIZON_ADMINS`                   | `tests/Feature/HorizonAccessTest.php`                |

## Behavior changes

- Horizon outside local now authorizes active `is_admin` users with two-factor instead of the removed `HORIZON_ADMINS` allowlist.
- Platform admins must confirm two-factor authentication before performing admin write actions (`POST /admin/admins`, `DELETE /admin/admins/{user}`, `PUT /admin/settings`) outside `local`.
- Removing an admin also deactivates the account, so the same email cannot be invited again.
- Admins land on `/dashboard` after sign-in. estatell sends them to `/admin`. This waits for the owner's admin page.

## Frontend contract

Pages the owner must build:

- `resources/js/pages/admin/dashboard.tsx`
- `resources/js/pages/admin/admins/index.tsx`
- `resources/js/pages/admin/settings/edit.tsx`

| Method and URL        | Route name            | Page component        | Props (Data class)                                 | Permission                               |
| --------------------- | --------------------- | --------------------- | -------------------------------------------------- | ---------------------------------------- |
| `GET /admin`          | `admin.dashboard`     | `admin/dashboard`     | None                                               | `auth`, `can:admin` (404 for non-admins) |
| `GET /admin/admins`   | `admin.admins.index`  | `admin/admins/index`  | `admins: App\Data\Platform\PlatformAdminData[]`    | `auth`, `can:admin`                      |
| `GET /admin/settings` | `admin.settings.edit` | `admin/settings/edit` | `settings: App\Data\Platform\PlatformSettingsData` | `auth`, `can:admin`                      |

| Form route                                             | Fields and rules                                                                                                | On success                                                | On refusal                                                                            |
| ------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| `POST /admin/admins` (`admin.admins.store`)            | `name`: `required\|string\|max:255`; `email`: `required\|string\|email\|max:255`                                | Flashes success toast, redirects to `admin.admins.index`  | Error toast (duplicate email or missing 2FA); 403 JSON if missing 2FA                 |
| `DELETE /admin/admins/{user}` (`admin.admins.destroy`) | None                                                                                                            | Flashes success toast, redirects to `admin.admins.index`  | Error toast (self-removal, last admin, or missing 2FA); 403 JSON if missing 2FA       |
| `PUT /admin/settings` (`admin.settings.update`)        | `require_go_live_approval`: `sometimes\|boolean`; `media_disk`: `sometimes\|in:local,r2` (R2 requires env keys) | Flashes success toast, redirects to `admin.settings.edit` | Validation error on `media_disk` if R2 unconfigured; error toast / 403 if missing 2FA |

## Results

```text
$ composer ci:check
pass: All 113 files are correctly formatted
pass: Found no warnings or lint errors in 65 files
tsc --noEmit: passed
{"tool":"pint","result":"passed"}
{"tool":"phpstan","result":"passed","errors":0}
{"tool":"pest","result":"passed","tests":88,"passed":88,"assertions":468,"duration_ms":5544}

$ composer audit
No security vulnerability advisories found.
```

## Open

- None.
