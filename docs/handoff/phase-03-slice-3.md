# Phase 03 slice 3: MillionSend transport and local mailbox

## Built

- `MillionSendTransport` in `app/Integrations/MillionSend/MillionSendTransport.php`, registered as the `millionsend` mailer in `AppServiceProvider` and `config/mail.php`.
- Config keys `MILLIONSEND_BASE_URL`, `MILLIONSEND_API_KEY`, and `MILLIONSEND_WEBHOOK_SECRET` in `config/services.php` and added empty to `.env.example`.
- Transport validation: fails loudly if `base_url` or `api_key` is missing; requires `https://` outside `local` and `testing`; refuses to send from inside a database transaction.
- HTTP settings: 5s connect timeout, 15s total timeout, redirects disabled (`withoutRedirecting()`), no transport-level retries.
- Supports `from`, `to`, `cc`, `bcc`, `reply_to`, `subject`, `html`, `text`, and base64 `attachments` (including inline `content_id`).
- Passes the provider message ID through Symfony's `SentMessage::setMessageId()`.
- Handles HTTP 422 `all_recipients_suppressed` without throwing or retrying, tracking suppression via an in-memory `WeakMap` (no custom email headers).
- Any other HTTP failure throws `TransportException` containing only the HTTP status code and provider error `name` (never response body, API key, address, or subject).
- Installed `redberry/mailbox-for-laravel` (`v3.0.0`) as a `--dev` dependency (`composer audit`: 0 advisories).
- Published `config/mailbox.php` locked strictly to `env('APP_ENV') === 'local'` so `/mailbox` does not exist outside local, and published `public/vendor/mailbox` assets so a fresh clone answers `200` on `/mailbox` in `local`.
- Added local-only auto-initialization in `AppServiceProvider` for `storage/app/mailbox/mailbox.sqlite` (gitignored, never PostgreSQL) with zero class references to the dev package so the app boots after `composer install --no-dev`.
- Updated `.env.example` to `MAIL_MAILER=mailbox` (leaving `.env` untouched and tests on `array`).

## Ported from estatell

| estatell file                                     | Roommah file                                            | Change                                                                                                                                                                                                                           |
| ------------------------------------------------- | ------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Services/Notifications/MillionSendTransport.php` | `app/Integrations/MillionSend/MillionSendTransport.php` | Moved to `Integrations/MillionSend`; removed mail-log writes (slice 4) and custom headers; added HTTPS, transaction, redirect, connect-timeout, and sanitized-error guards; passes provider ID via `SentMessage::setMessageId()` |

## Left out

- Mail log recording inside the transport (deferred to slice 4).
- Delivery webhook endpoint and signature verification (deferred to slice 4).

## Fixed while porting

| ID or new | Problem                                                                                                             | Fix                                                                                                                                         | Test                       |
| --------- | ------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------- |
| New       | estatell `MillionSendTransport` leaked up to 300 chars of provider response body in error strings                   | Error message now contains only HTTP status code and provider `name`                                                                        | `MillionSendTransportTest` |
| New       | estatell `MillionSendTransport` allowed redirects, had no connect timeout, no HTTPS check, and no transaction guard | Added `withoutRedirecting()`, `connectTimeout(5)`, `timeout(15)`, HTTPS check outside local/testing, and `DB::transactionLevel() > 0` guard | `MillionSendTransportTest` |
| New       | estatell `/mailbox` returned 500 on fresh clones due to missing published assets and uninitialized SQLite DB        | Committed `public/vendor/mailbox` assets and added local-only SQLite auto-init                                                              | `LocalMailboxTest`         |
| New       | Package default enabled `/mailbox` in every non-production environment (including staging/testing)                  | Locked `config/mailbox.php` to `env('APP_ENV') === 'local'`                                                                                 | `LocalMailboxTest`         |

## Behavior changes

- `MillionSendTransport` does not attach `X-Estatell-*` headers to messages; it uses `SentMessage::setMessageId()` for the provider ID and a `WeakMap` for suppressed status.
- `/mailbox` is disabled in `staging` and `testing` as well as `production` (strictly `local` only).

## Frontend contract

None. No new application pages or form routes in this slice (`/mailbox` is the local-only dev package dashboard).

## Results

- `composer audit`: No security vulnerability advisories found.
- Verified via `npm run check:fix` and `composer ci:check` (Pint, PHPStan, full Pest suite, frontend lint/typecheck) after finishing this report.

## Open

- Mail log (`mail_events`), delivery webhooks, admin `/admin/mail-log`, and device-code subject cleanup arrive in slice 4.
