# Phase 01 slice 1: Accounts

## Built

- Installed `spatie/laravel-data` (^4.23) and `spatie/laravel-typescript-transformer` (^3.3), registered `App\Providers\TypeScriptTransformerServiceProvider`, and generated `resources/js/types/generated.d.ts`.
- Added `App\Data\Accounts\AuthUserData` exposing only `id`, `name`, `email`, `avatar`, and `email_verified_at`, and updated `HandleInertiaRequests` to share it instead of the full `User` model (closes SEC-03).
- Added `users.deactivated_at` (not mass assignable), `User::isDeactivated()`, and `LogoutDeactivatedUsers` web middleware so deactivated users are refused across password login, passkey login (`Passkeys::authorizeLoginUsing`), remember-me cookies, active sessions, and password resets (`ResetUserPassword`).
- Kept public registration and its routes unchanged per owner decision.
- Added `sign_in_events` table, `App\Models\Accounts\SignInEvent` (with Laravel's `encrypted` cast for `ip_address` plus HMAC-SHA256 `ip_address_hash` blind index), `App\Enums\Accounts\SignInResult`, `DeviceDescriber`, `VisitorLocation`, `RecordSignIn`, `RecordSignOut`, `TouchSignInSession`, `PruneSignInEvents`, `PruneSignInEventsCommand` (scheduled daily at 03:40 on one server), `TrackSignInActivity` middleware, and auto-discovered auth event listeners in `app/Listeners/Accounts/`.
- Updated the `login` rate limiter in `RateLimitingServiceProvider` to fire `Illuminate\Auth\Events\Lockout` before throttling so lockouts are logged.

## Ported from estatell

| estatell file                                            | Roommah file                                             | Change                                                                                                         |
| -------------------------------------------------------- | -------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| `app/Http/Middleware/LogoutDeactivatedUsers.php`         | `app/Http/Middleware/LogoutDeactivatedUsers.php`         | Removed partner suspension branch (no partners yet); kept immediate logout and session invalidation            |
| `app/Http/Middleware/TrackSignInActivity.php`            | `app/Http/Middleware/TrackSignInActivity.php`            | Made `final` with `declare(strict_types=1)` and `App\Actions\Accounts\TouchSignInSession`                      |
| `app/Models/SignInEvent.php`                             | `app/Models/Accounts/SignInEvent.php`                    | Replaced `spatie/laravel-ciphersweet` with Laravel's `encrypted` cast and `ip_address_hash` HMAC-SHA256 column |
| `app/Enums/SignInResult.php`                             | `app/Enums/Accounts/SignInResult.php`                    | Kept cases and labels; dropped unused `Tone` dependency                                                        |
| `app/Services/Account/DeviceDescriber.php`               | `app/Services/Accounts/DeviceDescriber.php`              | Moved to `Accounts` module, `final` with strict types                                                          |
| `app/Services/Account/VisitorLocation.php`               | `app/Services/Accounts/VisitorLocation.php`              | Moved to `Accounts` module, `final` with strict types                                                          |
| `app/Actions/Account/RecordSignIn.php`                   | `app/Actions/Accounts/RecordSignIn.php`                  | Computes `ip_address_hash` alongside encrypted `ip_address`                                                    |
| `app/Actions/Account/RecordSignOut.php`                  | `app/Actions/Accounts/RecordSignOut.php`                 | Moved to `Accounts` module, `final` with strict types                                                          |
| `app/Actions/Account/TouchSignInSession.php`             | `app/Actions/Accounts/TouchSignInSession.php`            | Moved to `Accounts` module, `final` with strict types                                                          |
| `app/Actions/Account/PruneSignInEvents.php`              | `app/Actions/Accounts/PruneSignInEvents.php`             | Single bulk delete (no CipherSweet blind_indexes table)                                                        |
| `app/Providers/TypeScriptTransformerServiceProvider.php` | `app/Providers/TypeScriptTransformerServiceProvider.php` | `final` with strict types                                                                                      |

## Left out

- `spatie/laravel-ciphersweet`: replaced by Laravel's `encrypted` cast + `ip_address_hash` per `docs/packages.md`.
- `EnsurePasswordChanged` and `temporary_password*` checks: passwords are never stored in recoverable form (SEC-01).
- Partner suspension check in `LogoutDeactivatedUsers` and `Fortify::authenticateUsing`: partners arrive in Phase 20.
- Admin sign-in log page: waits for platform admin routes in Slice 3 / later admin UI.

## Fixed while porting

| ID or new | Problem                                                                                     | Fix                                                                                                            | Test                                             |
| --------- | ------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | ------------------------------------------------ |
| SEC-03    | `HandleInertiaRequests` sent the whole `User` model to the browser                          | Share `AuthUserData` with an explicit 5-field allowlist (`id`, `name`, `email`, `avatar`, `email_verified_at`) | `tests/Feature/Accounts/AuthUserDataTest.php`    |
| new       | Auth event listeners were hand-registered in `AppServiceProvider` using `app()`             | Moved to auto-discovered listener classes in `app/Listeners/Accounts/` with constructor injection              | `tests/Feature/Accounts/SignInLogTest.php`       |
| new       | Deactivation only checked password login and web middleware, not passkeys or password reset | Added `Passkeys::authorizeLoginUsing` and `ResetUserPassword` deactivation checks                              | `tests/Feature/Accounts/DeactivatedUserTest.php` |

## Behavior changes

- `auth.user` shared Inertia prop now contains only `id`, `name`, `email`, `avatar`, and `email_verified_at`.
- Deactivated users cannot sign in via password, passkey, remember-me cookie, or reset their password, and active sessions are signed out on the next web request.

## Frontend contract

None. No new pages are required for this slice; `resources/js/types/generated.d.ts` now exports `App.Data.Accounts.AuthUserData` and `App.Enums.Accounts.SignInResult`.

## Results

```text
$ composer ci:check
pass: All 111 files are correctly formatted
pass: Found no warnings or lint errors in 65 files
tsc --noEmit: passed
{"tool":"pint","result":"passed"}
{"tool":"phpstan","result":"passed","errors":0}
{"tool":"pest","result":"passed","tests":74,"passed":74,"assertions":295,"duration_ms":4506}

$ composer audit
No security vulnerability advisories found.
```

## Open

- None.
