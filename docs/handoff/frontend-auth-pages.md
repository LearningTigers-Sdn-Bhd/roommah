# Frontend auth pages: device verification and invitations

Branch `feat/invitation-device-pages`. Paths below start at `resources/js/` unless stated otherwise.

## Built

- `pages/auth/verify-device.tsx` with `features/auth/device-verification-form.tsx`: 6-digit new-device verification code entry (`InputOTP`, `inputMode="numeric"`, `autoComplete="one-time-code"`), wrong/expired code error display from server validation, live resend cooldown countdown synced to `resendInSeconds`, inline flash status/refusal feedback, and HTTP 429 rate-limit handling.
- `pages/auth/accept-invitation.tsx` and `pages/auth/accept-partner-invitation.tsx` sharing `features/auth/invitation-accept-form.tsx` and `features/auth/invitation-token.ts`: account setup form with read-only invited email (`autoComplete="username"`), full name (`autoComplete="name"`), password and confirmation (`autoComplete="new-password"`), context summary (property + role for staff; partner name for partner), verbatim server refusal display via `features/auth/use-auth-flash.ts`, and HTTP 429 rate-limit handling.
- `pages/auth/invitation-unavailable.tsx` and `pages/auth/partner-invitation-unavailable.tsx` sharing `features/auth/invitation-unavailable-notice.tsx`: clear unavailable state for invalid, expired, used, or revoked invitation links, showing the server's refusal text verbatim when redirected from a refused submission, plus a return link to log in.
- Added the 5 auth pages to `docs/frontend-plan.md`.

## Ported from estatell

| estatell file | Roommah file | Change                                                                                                    |
| ------------- | ------------ | --------------------------------------------------------------------------------------------------------- |
| None          | —            | Written fresh against Roommah's controllers, Form Requests, Data classes, and starter-kit auth components |

## Left out

No backend files were changed. Token props were not added to the invitation controllers; the pages derive `{token}` from Inertia's current URL and build POST form actions through Wayfinder (`@/routes/invitations` and `@/routes/partner-invitations`).

## Fixed while porting

| ID or new | Problem | Fix | Test |
| --------- | ------- | --- | ---- |
| None      | —       | —   | —    |

## Behavior changes

None. All 5 pages match the existing backend contracts and `AuthLayout` conventions.

## Frontend contract

| Method and URL                     | Route name                 | Page component                                                           | Props (Data class)                                    | Permission                           |
| ---------------------------------- | -------------------------- | ------------------------------------------------------------------------ | ----------------------------------------------------- | ------------------------------------ |
| `GET /login/verify-device`         | `login.otp.show`           | `auth/verify-device`                                                     | `email`, `resendInSeconds` (`DeviceVerificationData`) | `guest` (pending sign-in in session) |
| `GET /invitations/{token}`         | `invitations.show`         | `auth/accept-invitation` / `auth/invitation-unavailable`                 | `email`, `propertyName`, `roleName` / none            | `guest`                              |
| `GET /partner-invitations/{token}` | `partner-invitations.show` | `auth/accept-partner-invitation` / `auth/partner-invitation-unavailable` | `partnerName`, `email` / none                         | `guest`, `throttle:6,1`              |

| Form route                                                                         | Fields and rules                                                                                                 | On success                                                           | On refusal                                                                                                            |
| ---------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `POST /login/verify-device` (`login.otp.store`, `throttle:login-otp`)              | `code` (`required`, `string`, `regex:/^\d{6}$/`)                                                                 | Logs in, sets trusted device cookie, redirects via `LoginResponse`   | Validation error on `code` shown verbatim; HTTP 429 shown inline                                                      |
| `POST /login/verify-device/resend` (`login.otp.resend`, `throttle:login-otp`)      | None                                                                                                             | Flashes success toast, redirects back with fresh `resendInSeconds`   | Cooldown error toast shown verbatim; HTTP 429 shown inline and extends countdown                                      |
| `POST /invitations/{token}` (`invitations.accept`, `throttle:6,1`)                 | `name` (`required`, `string`, `max:255`), `password` (`required`, `string`, `confirmed`, `Password::defaults()`) | Creates verified staff user, logs in, redirects to `dashboard`       | `ActionRefused` error toast shown verbatim on redirect back; field errors shown next to inputs; HTTP 429 shown inline |
| `POST /partner-invitations/{token}` (`partner-invitations.accept`, `throttle:6,1`) | `name` (`required`, `string`, `max:255`), `password` (`required`, `string`, `confirmed`, `Password::defaults()`) | Creates verified partner user, logs in, redirects to `partner.index` | `ActionRefused` error toast shown verbatim on redirect back; field errors shown next to inputs; HTTP 429 shown inline |

## Results

- `npm run check`: pass (0 warnings or lint errors)
- `npm run types:check`: pass (0 errors)
- `npm run build`: pass
- `composer lint:check`: pass (3,401 files)
- Pest (`DeviceVerificationTest`: 9 passed, 87 assertions; `StaffInvitationTest`: 4 passed, 53 assertions; `PartnerAccessTest`: 8 passed, 67 assertions): 21 passed, 207 assertions

## Open

- Browser visual walkthrough (light/dark, 390 px and 1366 px) could not be run because the owner's dev server at `http://localhost:8000` was not running (`net::ERR_CONNECTION_REFUSED`).
