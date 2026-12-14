# Phase 18 slice 2: Stay links and guest lookup

## Built

- A public entry page exposes only the live property's name and code when Self Check-In is enabled.
- Staff can email a one-time link to the trusted booker, rotate it, or revoke access. The link carries the token in a URL fragment, not a request path or query parameter. Guests exchange it in the POST body for a scoped session grant.
- Manual lookup accepts the booking short code and the booker's existing email. It cannot discover or choose a single room in a multi-room booking. Staff issue a separate link for the intended stay.
- `booking_pre_check_in_tokens` stores hashes, the property and stay, expiry, redemption and revocation. The session holds only a grant ID; protected requests recheck it against live state. Expired, revoked, cross-property, ambiguous and invalid credentials get a generic refusal.

## Ported from estatell

| estatell file                                                                                                       | Roommah file                                                                                                    | Change                                                                                   |
| ------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| `app/Actions/Kiosk/IssueBookingPreCheckInToken.php`                                                                 | `app/Actions/SelfCheckIn/IssueStayLink.php`                                                                     | One-time redemption, safe delivery and explicit rotation.                                |
| `app/Actions/Concierge/OpenConciergeStay.php`, `app/Services/Concierge/{ConciergeStays,ConciergeLookupLockout}.php` | `app/Actions/SelfCheckIn/OpenStayAccess.php`, `app/Services/SelfCheckIn/StayAccess.php`, guest route middleware | Trust existing booker email, count both lookup modes and recheck a scoped session grant. |

## Left out

Name lookup, staff-ref lookup, direct stay-ID access, bearer credentials in URLs sent to the server, physical kiosk APIs and returning-guest ID-number authentication.

## Fixed while porting

| ID or new | Problem                                                         | Fix                                                                                                                                        | Test             |
| --------- | --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ | ---------------- |
| SEC-05    | Name alone or a booking code could open a guest's stay          | Require short code plus existing booker email, or a valid single-stay link. Generic refusal and shared guessing limit.                     | `StayAccessTest` |
| New       | Bearer links could leak to logs or grant access to another unit | Put the secret in the URL fragment, accept it only in a POST body, store only its hash, and resolve the exact unit from the session grant. | `StayAccessTest` |

## Behavior changes

Guest links are one-time credentials. A link is redeemed into a session, not retained as a reusable guest-facing URL. Staff rotation and revocation invalidate old links and sessions. A successful lookup does not reset failed attempts. Unauthorized callers cannot distinguish a missing stay from an expired or ambiguous one.

## Frontend contract

| Method and URL                            | Route name            | Page component        | Props                                                          | Permission                             |
| ----------------------------------------- | --------------------- | --------------------- | -------------------------------------------------------------- | -------------------------------------- |
| `GET /self-check-in/{property:code}`      | `self-check-in.entry` | `self-check-in/entry` | `property: {code, name}`                                       | Public; live property and feature on   |
| `GET /self-check-in/{property:code}/stay` | `self-check-in.stay`  | `self-check-in/stay`  | `property: {code, name}`, `stay: {arrivalDate, departureDate}` | Active session grant for this property |

| Form route                                                                      | Fields and rules                                                                                                                                          | On success                                 | On refusal                                                                                       |
| ------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------ | ------------------------------------------------------------------------------------------------ |
| `POST /self-check-in/{property:code}/access`                                    | JSON `token` or `short_code` + `email`, never both. Read `#stay=` locally, remove it from browser history before sending, and post the token in the body. | `200 {redirect}` for JSON, otherwise `303` | `404` with generic `message`; `429` with `Retry-After` after ten failed attempts in five minutes |
| `POST /p/{property}/reservations/{reservation}/units/{unit}/self-check-in/link` | No guest-supplied address                                                                                                                                 | Deliver to trusted email and redirect      | 404 for a foreign unit; no link when the trusted address is missing                              |
| `DELETE` same link endpoint                                                     | No form data                                                                                                                                              | Revoke access and redirect                 | 404 for a foreign unit                                                                           |
| `POST /admin/properties/{property}/self-check-in/feature`                       | Boolean `enabled`                                                                                                                                         | Update availability and redirect           | Platform admin and 2FA required                                                                  |

Staff issue and revoke require `registration-card.send-link` and property membership. Public access uses the existing web session and CSRF shield. Protected responses are private and not cacheable.

## Results

- SelfCheckIn, Registration and architecture: 52 passed, 453 assertions. Two independent PostgreSQL connections raced to redeem one link: one succeeded and one was refused.
- Pint and PHPStan: passed, 0 analysis errors. Composer audit: no security vulnerability advisories.
- PostgreSQL migration applied, rolled back and reapplied on the separate upgrade database. The existing property survived; the resulting schema has 139 migrations.

## Open

- Frontend must process the fragment on the entry page and must not emit bearer tokens in analytics or history.
- Keep session cookies secure and configure a shared database or Redis cache for lookup lockout. Peer addresses are taken from the server; deployments behind a proxy must account for shared peer addresses.
- Link delivery requires a concrete mail transport; logging or composite fallback mailers are refused. Queued link email payloads are encrypted, and dispatch is after commit.
- Shared files: additive route include in `routes/web.php`; middleware priority and self-check-in response privacy in `bootstrap/app.php`.
