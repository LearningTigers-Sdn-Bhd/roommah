# Phase 01 slice 2: New-device check

## Built

- Added `users.email_device_check` (boolean, default `true`, not mass assignable), `email_otps`, and `user_trusted_devices` tables.
- Added `App\Models\Accounts\EmailOtp`, `App\Models\Accounts\UserTrustedDevice`, and `UserTrustedDeviceFactory`.
- Added `App\Services\Accounts\NewDeviceCodes` (15-minute expiry, 60-second resend cooldown, 5 max attempts) and `App\Services\Accounts\TrustedDevices` (`roommah_device` cookie, 90-day sliding trust, SHA-256 token hash).
- Put the new-device check behind `config('auth.new_device_check')` (`AUTH_NEW_DEVICE_CHECK`), which is on by default and can ONLY be disabled when `$app->isLocal()` is true (production and tests always enforce it regardless of `.env`). Turned it off in local `.env` so the owner is not locked out before building the page.
- Added `App\Actions\Accounts\SendNewDeviceCode`, `ConfirmNewDeviceSignIn` (atomic attempt increment + atomic delete + session regeneration), `TrustDevice`, and `App\Actions\Fortify\RedirectIfTwoFactorOrNewDevice` wired via `Fortify::redirectUserForTwoFactorAuthenticationUsing()`.
- Added `App\Notifications\Accounts\NewDeviceCodeNotification` (sent synchronously with 6-digit code, device, IP, and location).
- Added `App\Http\Controllers\Accounts\DeviceVerificationController`, `VerifyDeviceRequest`, `DeviceVerificationData` (exported to `resources/js/types/generated.d.ts`), `routes/account.php`, and the `login-otp` rate limiter (10/min).

## Ported from estatell

| estatell file                                                | Roommah file                                                     | Change                                                                                                                                               |
| ------------------------------------------------------------ | ---------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Actions/Fortify/RedirectIfTwoFactorOrNewDevice.php`     | `app/Actions/Fortify/RedirectIfTwoFactorOrNewDevice.php`         | `final` with strict types and `App\Actions\Accounts\*`                                                                                               |
| `app/Services/Account/NewDeviceCodes.php`                    | `app/Services/Accounts/NewDeviceCodes.php`                       | Handles `CarbonImmutable` return from Eloquent cast                                                                                                  |
| `app/Services/Account/TrustedDevices.php`                    | `app/Services/Accounts/TrustedDevices.php`                       | Cookie renamed to `roommah_device`; removed demo branch; added `isEnabled()` enforcing local-only config flag via constructor-injected `Application` |
| `app/Actions/Account/SendNewDeviceCode.php`                  | `app/Actions/Accounts/SendNewDeviceCode.php`                     | `final` with strict types                                                                                                                            |
| `app/Actions/Account/ConfirmNewDeviceSignIn.php`             | `app/Actions/Accounts/ConfirmNewDeviceSignIn.php`                | Checks atomic delete count (`$deleted === 0`) to prevent concurrent code reuse, and regenerates the session after `Auth::login()`                    |
| `app/Actions/Account/TrustDevice.php`                        | `app/Actions/Accounts/TrustDevice.php`                           | Passes `secure: (bool) config('session.secure')` to `Cookie::make()`                                                                                 |
| `app/Http/Controllers/Auth/DeviceVerificationController.php` | `app/Http/Controllers/Accounts/DeviceVerificationController.php` | Injects `LoginResponse` instead of `app()`; uses `DeviceVerificationData` and `Toast`                                                                |
| `app/Notifications/NewDeviceCodeNotification.php`            | `app/Notifications/Accounts/NewDeviceCodeNotification.php`       | Uses standard Laravel `MailMessage` instead of custom markdown view                                                                                  |

## Left out

- Trusted devices management UI ("Forget this device") and expired trusted-device pruning (marked "Not yet" in estatell's doc).
- Admin skip in `TrustedDevices::requiresCheck()` (waits for `users.is_admin` in Slice 3).

## Fixed while porting

| ID or new | Problem                                                                                 | Fix                                                                                                      | Test                                                |
| --------- | --------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| new       | Concurrent requests with the right code could both pass `Hash::check` before `delete()` | Check affected row count of `EmailOtp::query()->whereKey()->delete()` and regenerate session after login | `tests/Feature/Accounts/DeviceVerificationTest.php` |
| new       | `TrustDevice` did not pass `secure` flag on the device cookie                           | Pass `secure: (bool) config('session.secure')` on `roommah_device` cookie                                | `tests/Feature/Accounts/DeviceVerificationTest.php` |
| new       | `DeviceVerificationController` used `app(LoginResponse::class)`                         | Constructor/method injection of `LoginResponse`                                                          | `tests/Arch/CodeRulesTest.php`                      |

## Behavior changes

- Password sign-ins on untrusted browsers redirect to `/login/verify-device` (`login.otp.show`) when `AUTH_NEW_DEVICE_CHECK` is active (always outside local).
- Existing login tests that test direct password login now use `User::factory()->withoutDeviceCheck()`.

## Frontend contract

Page the owner must build: `resources/js/pages/auth/verify-device.tsx`.

| Method and URL             | Route name       | Page component       | Props (Data class)                                                                      | Permission |
| -------------------------- | ---------------- | -------------------- | --------------------------------------------------------------------------------------- | ---------- |
| `GET /login/verify-device` | `login.otp.show` | `auth/verify-device` | `App\Data\Accounts\DeviceVerificationData` (`email: string`, `resendInSeconds: number`) | `guest`    |

| Form route                                              | Fields and rules                                | On success                                                       | On refusal                                                              |
| ------------------------------------------------------- | ----------------------------------------------- | ---------------------------------------------------------------- | ----------------------------------------------------------------------- |
| `POST /login/verify-device` (`login.otp.store`)         | `code`: `required`, `string`, `regex:/^\d{6}$/` | Signs in, sets `roommah_device` cookie, redirects to `dashboard` | Validation error on `code`; 429 after 10/min                            |
| `POST /login/verify-device/resend` (`login.otp.resend`) | None                                            | Flashes `toast` (`type: 'success'`) and redirects back           | Flashes `toast` (`type: 'error'`) during 60s cooldown; 429 after 10/min |

## Results

```text
$ composer ci:check
pass: All 112 files are correctly formatted
pass: Found no warnings or lint errors in 65 files
tsc --noEmit: passed
{"tool":"pint","result":"passed"}
{"tool":"phpstan","result":"passed","errors":0}
{"tool":"pest","result":"passed","tests":81,"passed":81,"assertions":376,"duration_ms":4813}

$ composer audit
No security vulnerability advisories found.
```

## Open

- None.
