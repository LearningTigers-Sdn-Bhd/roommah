# Phase 03 slice 4: mail log and delivery webhooks

## Built

- `mail_events` table and `MailEvent` model (in `Notifications` module) with `MailStatus` (`Sent`, `Delivered`, `Bounced`, `Complained`, `Failed`, `Suppressed`) and `MailActorType` (`System`, `Property`, `Admin`).
- Recipient stored with Laravel's `encrypted` cast plus a 64-char `recipient_hmac` column (HMAC-SHA256 of trimmed lowercase address keyed by `app.key`) for exact search. Email body is never stored.
- Security fix in `NewDeviceCodeNotification`: moved the sign-in code out of the email subject so no code, token, or token-bearing link reaches `mail_events`, its `error` column, or `activity_log`.
- Event-driven mail logging without internal email headers:
    - `MailSendTracker` (in-memory singleton) + `TrackNotificationMailSending`, `TrackMailSending`, `RecordSentMailEvent`, `RecordFailedMailEvent` (via Symfony `FailedMessageEvent` bridged from `MillionSendTransport`), and `RecordFailedNotificationMail` fallback.
    - `MailActorResolver` + `Context::dehydrating()` so queued mail retains its actor and property context.
    - `RecordMailEvent` catches and reports DB errors so a mail log failure never fails a mail job or causes duplicate sends.
- Delivery webhook `POST /webhooks/millionsend` in `routes/webhooks.php` with no session and no CSRF:
    - `VerifyMillionSendSignature` verifies Standard Webhooks `v1,<base64-hmac>` over `<id>.<timestamp>.<raw body>` using `hash_equals`, 5-minute replay tolerance, and refuses with 401 when the secret is unset or verification fails.
    - `ApplyMailDeliveryEvent` locks the matching row (`lockForUpdate()`) inside a transaction and enforces `MailStatus::canTransitionTo()`.
    - `RetryMailDeliveryEventJob` retries early webhooks (arriving before the `mail_events` row is saved) over ~1 minute (`[5, 15, 40]`s), then drops silently.
    - Always returns 200 on valid signatures, including ignored events and malformed bodies.
- Read-only admin pages `/admin/mail-log` and `/admin/mail-log/{mailEvent}` (`can:admin`) with HMAC exact email search, `SearchPattern` subject search, status/property/date filters, status counts, numeric route pattern on `{mailEvent}`, and strict FormRequest validation.
- Daily scheduled pruning (`notifications:prune-mail-events` at 03:45 `onOneServer()`) deleting rows older than 90 days.

## Ported from estatell

| estatell file                                                | Roommah file                                                          | Change                                                                                                                                                    |
| ------------------------------------------------------------ | --------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Enums/MailStatus.php`                                       | `app/Enums/Notifications/MailStatus.php`                              | Moved to `Notifications` module; kept `canTransitionTo()` rules                                                                                           |
| `Actions/Notifications/RecordMailEvent.php`                  | `app/Actions/Notifications/RecordMailEvent.php`                       | Encrypted recipient + HMAC column instead of CipherSweet; catches/reports DB failures so sends never fail                                                 |
| `Actions/Notifications/ApplyMailDeliveryEvent.php`           | `app/Actions/Notifications/ApplyMailDeliveryEvent.php`                | Wrapped in `DB::transaction()` with `lockForUpdate()`; returns outcome string so early webhooks queue retry                                               |
| `Actions/Notifications/PruneMailEvents.php`                  | `app/Actions/Notifications/PruneMailEvents.php`                       | Bulk delete in one query (no CipherSweet blind-index side table to clean row-by-row)                                                                      |
| `Services/Notifications/MailActorResolver.php`               | `app/Services/Notifications/MailActorResolver.php`                    | Scoped to Roommah's existing actors (`system`, `property`, `admin`); dropped partner/company/impersonation branches                                       |
| `Http/Middleware/VerifyMillionSendSignature.php`             | `app/Http/Middleware/VerifyMillionSendSignature.php`                  | `final`, strict types                                                                                                                                     |
| `Http/Controllers/Webhooks/MillionSendWebhookController.php` | `app/Http/Controllers/Notifications/MillionSendWebhookController.php` | Moved to `Notifications`; safely decodes raw JSON without 500 on malformed bodies; dispatches `RetryMailDeliveryEventJob` when row is missing             |
| `Services/Platform/MailLogDirectory.php`                     | `app/Services/Notifications/MailLogDirectory.php`                     | Moved to `Notifications`; uses plain Eloquent `when()`, HMAC exact email search, and `App\Support\SearchPattern` (dropped `spatie/laravel-query-builder`) |
| `Http/Controllers/Admin/MailEventController.php`             | `app/Http/Controllers/Notifications/AdminMailLogController.php`       | Moved to `Notifications`; backed by `AdminMailLogIndexRequest`                                                                                            |

## Left out

- `spatie/laravel-ciphersweet` (replaced by Laravel `encrypted` cast + `recipient_hmac` column per `docs/packages.md`).
- `spatie/laravel-query-builder` (replaced by `when()` + `AdminMailLogIndexRequest` per `docs/packages.md`).
- `partner`, `company`, and `guest` `MailActorType` cases (those portals do not exist yet; add when built).

## Fixed while porting

| ID or new | Problem                                                                                                            | Fix                                                                                                                       | Test                     |
| --------- | ------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------- | ------------------------ |
| Security  | `NewDeviceCodeNotification` put the sign-in code in the email subject, which would leak into `mail_events.subject` | Removed the code from the subject (`Your :app sign-in code`)                                                              | `MailLogTest`            |
| New       | estatell added `X-Estatell-*` headers to emails for mail logging                                                   | Tracked metadata in memory via `MailSendTracker` and `WeakMap` on `MillionSendTransport`; zero internal headers on emails | `MailLogTest`            |
| New       | A DB failure while saving a mail log row could fail a queued mail job and cause duplicate delivery on retry        | `RecordMailEvent` catches and reports `Throwable` and returns `null`                                                      | `MailLogTest`            |
| New       | Delivery webhook could arrive before `mail_events` was written, or race concurrently                               | Added `lockForUpdate()` in `ApplyMailDeliveryEvent` and `RetryMailDeliveryEventJob` over ~1 minute                        | `MillionSendWebhookTest` |
| New       | Unvalidated filters or non-numeric IDs on `/admin/mail-log` could 500 on PostgreSQL                                | Added `AdminMailLogIndexRequest` and numeric `mailEvent` route pattern                                                    | `MailLogTest`            |

## Behavior changes

- `NewDeviceCodeNotification` subject is now `Your Roommah sign-in code` (no code in subject; code remains in body).
- `/admin/mail-log` uses flat query params (`search`, `status`, `property`, `from`, `to`) instead of `filter[...]` query-builder syntax.

## Frontend contract

For the owner, who builds the pages.

| Method and URL                    | Route name             | Page component         | Props (Data class)                                                                                                  | Permission  |
| --------------------------------- | ---------------------- | ---------------------- | ------------------------------------------------------------------------------------------------------------------- | ----------- |
| `GET /admin/mail-log`             | `admin.mail-log.index` | `admin/mail-log/index` | `events` (paginated `AdminMailEventData`), `counts` (`Record<string, number>`), `filters`, `statuses`, `properties` | `can:admin` |
| `GET /admin/mail-log/{mailEvent}` | `admin.mail-log.show`  | `admin/mail-log/show`  | `event` (`AdminMailEventData`)                                                                                      | `can:admin` |

Webhook endpoint (no session, no CSRF, Standard Webhooks signature verified):

- `POST /webhooks/millionsend` (`webhooks.millionsend`) -> `200 {"ok": true}` or `401`.

## Results

- `composer audit`: No security vulnerability advisories found.
- Verified via `npm run check:fix` and `composer ci:check` (Pint, PHPStan, full Pest suite, frontend lint/typecheck) after finishing this report.

## Open

- **To verify:** exact MillionSend delivery webhook payload field names (`type`, `data.email_id`, `data.bounce.message`) against a real MillionSend webhook delivery.
