# Phase 01: Accounts and platform

Sign in safely, and give platform admins a place to work.

## Read

- estatell `docs/01-platform/01`, `02`, `03`, `07`, `09`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Account`, `Actions/Fortify`, `Actions/Platform` (admins and settings only)
- `Services/Account`, `Services/Platform`
- `Http/Middleware`: `EnsurePasswordChanged`, `LogoutDeactivatedUsers`, `TrackSignInActivity`, `RequireSupportTwoFactor`, `EnsureEmailIsVerified`

## Tables

`email_otps`, `user_trusted_devices`, `sign_in_events`, `platform_settings`, `features`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice            | Build                                                                                                                                                                                                                                |
| --- | ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1   | Accounts         | Close public registration if the owner confirms that properties are created by admins or invited owners. Deactivated users are signed out at once. Sign-in log with 90-day prune. Send `AuthUserData` to the browser, not the model. |
| 2   | New-device check | After the password, a new device needs an emailed code. Code stored as a hash, short expiry, limited tries, trusted device token stored as a hash.                                                                                   |
| 3   | Platform admin   | `is_admin` gate that answers 404 to others, admin list, invite and remove, two-factor required by default, platform settings.                                                                                                        |
| 4   | Feature flags    | Pennant scoped to the property. One class per feature. Only flags whose phase is built.                                                                                                                                              |

## Watch out

- Two-factor and passkeys already come from Fortify. Do not rebuild them.
- An admin must not be able to remove the last admin.
- Passwords are never kept readable (SEC-01), so `EnsurePasswordChanged` may not be needed.

## Must be tested

- A non-admin gets 404 on `/admin`
- An expired, reused or guessed device code is refused and throttled
- The shared props contain no field outside the allowlist

## Done when

An admin can sign in with two-factor and manage settings. SEC-03 and SEC-09 are closed.
