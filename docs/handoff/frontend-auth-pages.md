# Frontend auth pages: device verification and invitations

Branch `feat/invitation-device-pages`. Paths below start at `resources/js/` unless stated otherwise.

## Built

- `pages/auth/verify-device.tsx` with `features/auth/device-verification-form.tsx`: 6-digit new-device verification code entry (`InputOTP`, `inputMode="numeric"`, `autoComplete="one-time-code"`), wrong/expired code error display from server validation, live resend cooldown countdown synced to `resendInSeconds`, resend status shown by the global toast, and HTTP 429 rate-limit handling.
- `pages/auth/accept-invitation.tsx` and `pages/auth/accept-partner-invitation.tsx` sharing `features/auth/invitation-accept-form.tsx` and `features/auth/invitation-token.ts`: account setup form with read-only invited email (`autoComplete="username"`), full name (`autoComplete="name"`), password and confirmation (`autoComplete="new-password"`), context summary (property + role for staff; partner name for partner), server refusals shown by the global toast, and HTTP 429 rate-limit handling shared through `features/auth/rate-limit.ts`.
- `pages/auth/invitation-unavailable.tsx` and `pages/auth/partner-invitation-unavailable.tsx` sharing `features/auth/invitation-unavailable-notice.tsx`: clear unavailable state for invalid, expired, used, or revoked invitation links, plus a return link to log in.
- Added the 5 auth pages to `docs/frontend-plan.md`.

## Ported from estatell

| estatell file | Roommah file | Change                                                                                                    |
| ------------- | ------------ | --------------------------------------------------------------------------------------------------------- |
| None          | —            | Written fresh against Roommah's controllers, Form Requests, Data classes, and starter-kit auth components |

## Left out

Token props were not added to the invitation controllers; the pages derive `{token}` from Inertia's current URL and build POST form actions through Wayfinder (`@/routes/invitations` and `@/routes/partner-invitations`).

## Fixed while porting

| ID or new | Problem                                                                                                                                                                                                                                                                | Fix                                                                                                                            | Test                                |
| --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------- |
| New       | Outside local, every response sent `Referrer-Policy: no-referrer`. After an in-app visit, `back()` could not tell which page a form came from, so a refused form returned to the last full page load. A wrong device code returned to the log in page with no message. | `SecurityHeaders` sends `same-origin`. Other sites still receive no referrer, and a page that sets a stricter policy keeps it. | `SecurityTest`, `PartnerAccessTest` |
| New       | Partner invitations counted page views and submissions together, so the third refused password blocked the page for a minute.                                                                                                                                          | Views have their own limit (30 a minute). Submissions stay at 6 a minute.                                                      | `PartnerAccessTest`                 |

## Behavior changes

- Every form outside local now returns to its own page after a refusal.
- The app sends the referrer to itself. This replaces the `no-referrer` default from the security phase.

## Frontend contract

| Method and URL                     | Route name                 | Page component                                                           | Props (Data class)                                    | Permission                           |
| ---------------------------------- | -------------------------- | ------------------------------------------------------------------------ | ----------------------------------------------------- | ------------------------------------ |
| `GET /login/verify-device`         | `login.otp.show`           | `auth/verify-device`                                                     | `email`, `resendInSeconds` (`DeviceVerificationData`) | `guest` (pending sign-in in session) |
| `GET /invitations/{token}`         | `invitations.show`         | `auth/accept-invitation` / `auth/invitation-unavailable`                 | `email`, `propertyName`, `roleName` / none            | `guest`                              |
| `GET /partner-invitations/{token}` | `partner-invitations.show` | `auth/accept-partner-invitation` / `auth/partner-invitation-unavailable` | `partnerName`, `email` / none                         | `guest`, 30 views a minute           |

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

## Audit

**Verdict: PASS** after the fixes below.

**Fixed during audit**

- The two problems under "Fixed while porting".
- Server messages appeared twice, once inline and once as a toast. The inline copy is gone.
- The code field lost focus after a wrong code. It now stays focused and empty, ready for the next try.
- The rate-limit message was written twice. Both forms share one helper.

**Checked**

- Both invitation pages and both unavailable pages at 390 px and 1366 px, in light and dark, with no horizontal overflow.
- Mismatched password, accepted, used and revoked links, an email that already has an account, and the submission limit.
- Device code: wrong code, resend, rate limit and correct code.
- The browser test ran the built pages against the real kernel and a separate test database, without a web server.

**Carried**

- `GET /partner` has no page yet, so a new partner lands on a missing page after accepting. A later wave builds it.
- Password rules are not shown before the first refusal. Production asks for 12 characters with mixed case, a number and a symbol.

**Not verified**

- A real phone, a screen reader and real email delivery.
