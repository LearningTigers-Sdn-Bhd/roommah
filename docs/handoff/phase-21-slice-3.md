# Phase 21 slice 3: outgoing webhooks

## Built

- Webhook endpoints per property: name, HTTPS URL, events, on/off switch. Property staff with `settings.manage` manage them (D-039).
- Signed delivery. Each try is signed with the endpoint's current secret. Headers are listed under Frontend contract.
- Retries with backoff: 1 minute, 5 minutes, 15 minutes, 1 hour. Five tries at most. A 4xx answer other than 408 or 429 is a refusal and is not tried again.
- Auto-disable: an endpoint with no success for three days is turned off, and the reason is shown.
- Delivery log: one row per event and endpoint, with the payload as sent. Every try is kept in an append-only table.
- Send test event: a made-up event in the real payload shape.
- Secret rotation: the new secret is shown once. Retries from then on sign with it.
- Retry a refused or failed delivery: same event id and body, on the same row.
- Retention: `webhooks:prune` deletes delivery logs older than 30 days, with their tries. It runs daily at 03:50, once per server.
- Events wired: `einvoice.validated`, `einvoice.rejected`, `einvoice.cancelled`.

## Ported from estatell

| estatell file                                 | Roommah file                                             | Change                                                   |
| --------------------------------------------- | -------------------------------------------------------- | -------------------------------------------------------- |
| `docs/32-webhooks/01-outgoing-webhooks.md`    | `docs/decisions.md` D-039, D-040                         | Read for the rules. Some changed (see Behavior changes). |
| `Models/Webhook*`                             | `app/Models/Webhooks/*`                                  | Clean models. Encrypted secret, hidden.                  |
| `Enums/WebhookEvent`, `WebhookDeliveryStatus` | `app/Enums/Webhooks/*`                                   | Three e-invoice events and a test event only.            |
| `Jobs/BroadcastWebhookJob`                    | `app/Jobs/Webhooks/DeliverWebhookDelivery.php`           | One try per run. The retry is scheduled with `delay()`.  |
| `Services/Webhooks/*`                         | `app/Services/Webhooks/*`, `app/Integrations/Webhooks/*` | HTTP only through the integration.                       |

## Left out

- **Events for bookings, stays, payments, guests, housekeeping and operations.** They need their modules to call `DispatchWebhookEvent`. See D-040.
- **The events list page and the delivery sheet.** Backend only. The owner builds the pages.
- **Guest name, email, phone and country in payloads.** Not sent in this slice: the events wired here carry no guest data.
- **The muted mode** for imports. Nothing imports yet.

## Fixed while porting

| ID or new | Problem                                                                    | Fix                                                                                                                                                          | Test                                                                                           |
| --------- | -------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------- |
| SEC-08    | Outgoing URLs only needed `https://`. They could reach internal addresses. | Refused when saved, and again at each send after the DNS lookup. The connection is pinned to the checked address. Redirects are off. Only https on port 443. | `WebhookDeliveryTest`: refused at save; refused at send with no request; redirect not followed |
| new       | A retry could sign with an old secret.                                     | Each try reads the endpoint's current secret and signs with it.                                                                                              | `WebhookDeliveryTest`, retry after rotation                                                    |
| new       | Delivery tries could be edited or deleted.                                 | A database trigger refuses both, except inside the retention command.                                                                                        | `WebhookDeliveryTest`, append-only                                                             |

## Behavior changes

- Property staff manage webhooks, not only platform admins (D-039).
- Endpoints are turned off after three days without a success. estatell emails the platform admins. Roommah does not send that email yet (see Open).
- The payload is stored as jsonb. PostgreSQL keeps the keys but not their order. The contract is the set of keys.

## Frontend contract

For the owner, who builds the pages.

Headers on every delivery:

| Header              | Value                                                                                                  |
| ------------------- | ------------------------------------------------------------------------------------------------------ |
| `Roommah-Event`     | The event name, for example `einvoice.validated`                                                       |
| `Roommah-Delivery`  | The event id: `evt_` and 32 hex characters. The same for every try and for every endpoint of one fact. |
| `Roommah-Timestamp` | Unix time in seconds, when this try was signed                                                         |
| `Roommah-Signature` | `v1=` and the HMAC-SHA256 of `{timestamp}.{body}`, keyed with the endpoint's secret, in hex            |

Body: `id`, `event`, `version` (1), `occurred_at` (Malaysia time, ISO 8601), `test`, `property` (`code`, `name`, `timezone`), `data`.

For `einvoice.*`, `data` holds `submission_id`, `scope`, `type`, `status`, `document_number`, `lhdn_uuid`, `total_amount` and `currency`. No buyer details and no LHDN reasons.

| Method and URL                                                          | Route name                           | Page component                                          | Props                                | Permission        |
| ----------------------------------------------------------------------- | ------------------------------------ | ------------------------------------------------------- | ------------------------------------ | ----------------- |
| GET `/p/{property:code}/settings/webhooks`                              | `settings.webhooks.index`            | `settings/webhooks/index`                               | `endpoints` (no secret), `events`    | `settings.manage` |
| POST `/p/{property:code}/settings/webhooks`                             | `settings.webhooks.store`            | redirect; the secret is flashed once as `webhookSecret` | none                                 | `settings.manage` |
| PUT `/p/{property:code}/settings/webhooks/endpoints/{endpoint}`         | `settings.webhooks.update`           | redirect                                                | none                                 | `settings.manage` |
| POST `/p/{property:code}/settings/webhooks/endpoints/{endpoint}/rotate` | `settings.webhooks.rotate`           | redirect; the new secret flashed once                   | none                                 | `settings.manage` |
| POST `/p/{property:code}/settings/webhooks/endpoints/{endpoint}/test`   | `settings.webhooks.test`             | redirect                                                | none                                 | `settings.manage` |
| GET `/p/{property:code}/settings/webhooks/deliveries`                   | `settings.webhooks.deliveries.index` | `settings/webhooks/deliveries`                          | `deliveries` (paginated, no payload) | `settings.manage` |
| GET `/p/{property:code}/settings/webhooks/deliveries/{delivery}`        | `settings.webhooks.deliveries.show`  | `settings/webhooks/delivery`                            | `delivery`, `attempts`               | `settings.manage` |
| POST `/p/{property:code}/settings/webhooks/deliveries/{delivery}/retry` | `settings.webhooks.deliveries.retry` | redirect                                                | none                                 | `settings.manage` |

| Form route    | Fields and rules                                                                                 | On success | On refusal                        |
| ------------- | ------------------------------------------------------------------------------------------------ | ---------- | --------------------------------- |
| store, update | `name` (up to 100), `url` (https, up to 2048), `events` (at least one of the three), `is_active` | Redirect   | Refusal toast with the URL reason |

## Results

Run from the worktree on branch `feat/finance-compliance`. Tests used the local database `roommah_finance_test`. Nothing reached a real host: the tests use a fake DNS table and `Http::preventStrayRequests()`.

```text
vendor/bin/pint --format agent                  {"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G    {"tool":"phpstan","result":"passed","errors":0}
php artisan test tests/Feature/Webhooks         12 passed
full suite, parallel                            1779 passed, 0 failed
```

## Open

- **Not verified:** the DNS lookup uses PHP's `dns_get_record`. It is not tested against a real resolver or a rebinding host. The tests fake DNS.
- **Not verified:** the pinned connection uses cURL's `CURLOPT_RESOLVE`. The tests fake the HTTP layer, so the pinning is not exercised on the network.
- **Email to platform admins** when an endpoint is turned off. Not built.
- **Events for other modules.** Not wired. See D-040.

## Audit

Verdict: merged, phase not closed. The built code passed the audit with one small fix. Two required parts of slice 2 are missing.

Fixed during the audit:

- The webhook DNS pin passed an IPv6 address to curl without brackets. curl then misreads the colons, so the pin may not apply. IPv6 addresses are now bracketed. Test: `WebhookTransportTest`, which fails without the fix.

SEC-08 is closed. URLs are checked when saved and again after DNS resolution at send time, the connection is pinned to the checked address, redirects are off, and only https on port 443 is allowed.

Checked: Pint, PHPStan, the Commissions, EInvoice, Webhooks, BookingEngine, SelfCheckIn and CityLedger feature tests, the Commissions unit tests, and `composer audit`. No `resources/js` or `resources/css` changes and no cut-list code. Every new route parameter answers 404, never 500, for `abc`, `99999999999999999999` and `1e99999999`. Commission entries and e-invoice submissions have unique keys and CHECK constraints, and a timeout from LHDN leaves the record pending rather than failed.

Open before the phase can close:

1. Version 1.1 signing (D-035). LHDN lists 1.1 as the current version and says the unsigned 1.0 will be retired on a date not yet announced.
2. Credit notes on stays with tax. They are refused today. Most Malaysian stays carry SST, so most credit notes cannot be issued.
3. The LHDN sandbox run with real credentials, by the owner.

Accepted gaps: individual guest buyers go into the monthly summary (D-036). Only the e-invoice webhook events are wired (D-040). There is no guest e-mail, no rejection notice and no resubmit with a tax number.
