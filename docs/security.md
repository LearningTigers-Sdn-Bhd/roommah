# Security register

Problems found while reviewing estatell on 2026-12-11. Do not copy them. Each one needs its fix **and** a test in the phase shown.

This list is a start, not a limit. Review every file you port. Add a row when you find something new.

**Confirmed** means it was read in the code. **Verify** means it looks wrong and the executor must check it.

## Must fix

| ID     | Problem in estatell                                                                                                                                              | Fix in Roommah                                                                                                                                        | Phase | State                                                                   |
| ------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ----- | ----------------------------------------------------------------------- |
| SEC-01 | `users.temporary_password` keeps a login password in recoverable form, and Actions export lists of them to PDF and CSV for staff, partners, companies and owners | Invite by email. Single-use token stored as a hash, 72-hour expiry. The user sets their own password. No stored or exported password anywhere         | 02    | Closed — `invites replace recoverable passwords`, `StaffInvitationTest` |
| SEC-02 | `PropertyOtaCredential` stores hotel logins for Booking.com, Airbnb and others. estatell's own docs forbid it                                                    | Do not port. Channel connection uses Channex only                                                                                                     | 15    | Closed                                                                  |
| SEC-03 | `HandleInertiaRequests` sends the whole `User` model to the browser. Roommah's starter kit does the same today                                                   | Send a small `AuthUserData` with an allowlist                                                                                                         | 01    | Closed — `shared auth.user prop contains only the allowlisted fields`   |
| SEC-04 | Exports do not guard against spreadsheet formulas. A guest can enter a name such as `=HYPERLINK(...)` on a public form and it runs when staff open the file      | One `Support\SpreadsheetCell` helper that all exports use. Prefix text that starts with `=`, `+`, `-`, `@`, tab or carriage return, also after spaces | 14    | Closed                                                                  |
| SEC-05 | When `concierge_name_check_in_enabled` is on, a guest's full name alone can open a stay with no saved ID                                                         | Do not port name lookup. Use booking code plus a second fact, with lockout                                                                            | 18    | Closed                                                                  |
| SEC-06 | `ReplayIdempotentRequest` ignores the request body, so one key with a different body replays the first answer. The key is also optional on payments              | Store a body fingerprint and answer 409 on a mismatch. Require the key on every write that moves money                                                | 16    | Closed                                                                  |
| SEC-07 | A paid gateway order that matches none of our payments is marked processed with no alert, so money can disappear quietly                                         | Save it as unmatched and alert finance. Compare amount and currency before posting                                                                    | 16    | Closed                                                                  |
| SEC-08 | Outgoing webhook URLs only need to start with `https://`. They can point at internal addresses                                                                   | Reject private, loopback, link-local and metadata addresses when saving **and** after DNS lookup when sending. Keep redirects off                     | 21    | Closed                                                                  |
| SEC-09 | Two-factor for platform admins is off unless `SUPPORT_REQUIRE_2FA` is set                                                                                        | On by default. Only the local environment may turn it off                                                                                             | 01    | Closed — `admin two factor cannot be disabled outside local`            |
| SEC-10 | On `/api/*`, an authentication failure that reaches the exception handler becomes a 500                                                                          | Return 401 in the standard error shape. Keep 500 for real faults and report them                                                                      | 16    | Closed                                                                  |

## Harden

| ID     | Problem                                                                                                                                | Fix                                                                                                                        | Phase | State                                                               |
| ------ | -------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- | ----- | ------------------------------------------------------------------- |
| SEC-11 | No `Model::shouldBeStrict()`, no morph map                                                                                             | Add both                                                                                                                   | 00    | Closed — `strict models require mapped relations`                   |
| SEC-12 | 12 open advisories in estatell's `guzzle` and `laravel/framework` versions. Roommah has none today                                     | `composer audit` in the definition of done and in CI                                                                       | 00    | Closed — `CI audits dependencies`                                   |
| SEC-13 | Session data is not encrypted                                                                                                          | `SESSION_ENCRYPT=true` and `SESSION_SECURE_COOKIE=true` outside local                                                      | 00    | Closed — `responses outside local protect sessions and framing`     |
| SEC-14 | Ledger lookups by idempotency key prefix have no property filter (`MoveFolioCredit`, `CheckOutGroup`)                                  | Scope by property and verify `posting_group` ownership. `MoveFolioCredit` and `CheckOutGroup` fixed and regression-tested. | 10–11 | Fixed                                                               |
| SEC-15 | Some searches put `%` and `_` from the user straight into `ilike` (`ArInvoiceDirectory`, `CommissionBookings`)                         | One escaping helper, used everywhere                                                                                       | 02    | Closed — `search treats SQL wildcards literally`                    |
| SEC-16 | Only one PDF builder turns off remote files and PHP itself. The rest rely on package defaults. Templates print raw HTML with `{!! !!}` | One PDF factory that turns off remote, PHP and JavaScript. Raw HTML only from Markdown rendered with `html_input => strip` | 09    | Closed                                                              |
| SEC-17 | A partner can open any of its properties as staff, including guest data                                                                | Two-factor, reason, owner notice, read-only by default, full audit trail                                                   | 20    | Closed                                                              |
| SEC-18 | Keyport device routes have no rate limit after pairing                                                                                 | Add one                                                                                                                    | 25    | Deferred to 25 — Keyport pairing and device routes do not exist yet |
| SEC-19 | The booking API accepts the guest's IP address from the caller and uses it for lockout                                                 | Trust it only from microsite tokens, never from property API tokens                                                        | 16    | Closed                                                              |
| SEC-20 | The source assistant reads its thread's stay without rechecking the grant and property.                                                | Recheck the redeemed SelfCheckIn grant, its stay, and property scope in every stay tool call.                              | 22    | Fixed                                                               |

## Good in estatell: keep it

- Webhook signatures checked with `hash_equals`, timestamps limited to five minutes, refused when no secret is set.
- Guest link tokens stored as SHA-256 hashes with an expiry.
- Integration secrets and door codes use `encrypted` casts.
- Unknown property or a property without access answers 404, so codes cannot be guessed.
- Identity scans on a private disk, with purge by retention days.
- `lockForUpdate()` around bookings and money.

## Checks for every endpoint

- [ ] Signed in, or protected by a token or signed link, and rate limited if public.
- [ ] Permission checked on the route, not only hidden in the page.
- [ ] Every id in the URL and body belongs to the current property. Test with another property's id and expect 404 or 422.
- [ ] Only `validated()` input reaches the Action. Status, price and `property_id` never come from the browser.
- [ ] Two identical requests at the same moment do not book, charge or refund twice.
- [ ] Uploads: type checked by content, size limited, random file name, private disk.
- [ ] Personal data is not in logs, activity log text, URLs or error messages.
- [ ] Props contain only what this user may see.
