# Phase 15 slice 4: admin and owner backend, OTA catalogue, and certification checklist

## Built

- Global OTA catalogue management: `AdminOtaChannelController` (`index`, `store`, `update`, `active`, `reorder`), `OtaChannelRequest`, `ReorderOtaChannelsRequest`, `SetOtaChannelActiveRequest`, `OtaChannelData`, and `routes/admin/ota-channels.php` (`admin.channels.index`, `.store`, `.reorder`, `.update`, `.active.update`) reusing Slice 1 actions with `can:admin` and `admin.2fa` on all mutations.
- Admin property Channels tab extensions:
    - Extended `ChannelOverview`, `ChannelOtaRowData` (`canImport`, `bookings30d`), `ChannelSyncedRoomTypeData`, `ChannelAlertData`, and `ChannelRevisionData` so the admin tab renders mapped Channex items, open alerts, failed bookings, last 20 revisions, and 30-day OTA counts in a fixed query budget.
    - Added recovery and import actions: `ResolveChannelAlert`, `RetryChannelRevision`, `ImportFutureBookings`, and `AdminChannelOperationsController` with property scoping via `ChannelAccess::alert()` and `ChannelAccess::revision()`, plus `OtaChannel::canImportFutureBookings()`.
    - Extended `AdminChannelController` (`fullRefresh`, `certification`) and `AdminChannelConnectionController` (`test` JSON endpoint returning `{ ok, message }` without persisting connections).
    - Added `ChannelCertificationChecklist` exposing structured certification readiness (`readyForStagingTest`, `stagingVerified`, `pendingReason`, `items`, `lastAriTaskId`) distinguishing verified local fakes from pending staging confirmation.
- Owner/staff read-only Channels page:
    - `ChannelController`, `ChannelOwnerOverview`, `ChannelOwnerOtaData`, `ChannelOwnerBookingData`, and `routes/staff/channels.php` (`GET /p/{property:code}/channels`, `channels.index`) gated by `auth`, `property.access`, `property.live`, `channels`, and `can:channel.view`.
    - Shows only live/paused/connecting OTA status, 30-day saved counts, structure capability support, and the last 10 saved channel bookings; strips all Channex identifiers, hotel IDs, internal errors, alerts, and unsaved revisions.
- Security hardening (`SEC-02`):
    - Filtered `password` and `secret` params from both `ChannelConnectForm` and `ChannexChannelMapper`.
    - Fixed `StoreChannelConnectionRequest` validation from the invalid `'scalar'` rule to an explicit scalar + 255-character closure check returning 422 cleanly on nested input instead of 500.

## Ported from estatell

| estatell file                           | Roommah file                                                                                | Change                                                                                                                            |
| --------------------------------------- | ------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| `OtaChannelController.php`              | `app/Http/Controllers/Channels/AdminOtaChannelController.php` + `routes/admin/ota-channels` | Added optional `channex_code` validation, explicit `User` actor typing, and Roommah `Toast` flashes.                              |
| `PropertyChannelController.php`         | `AdminChannelController.php` + `AdminChannelOperationsController.php`                       | Split recovery (`retryRevision`, `resolveAlert`, `importBookings`) into `AdminChannelOperationsController` (`<= 4` methods).      |
| `PropertyChannelConnectionController`   | `app/Http/Controllers/Channels/AdminChannelConnectionController.php`                        | Added `test()` JSON endpoint reusing `StoreChannelConnectionRequest` and `ChannelConnectionChecker`.                              |
| `ChannelTabData` / `ChannelOtaOverview` | `ChannelOverview.php` + `OtaChannel::canImportFutureBookings()`                             | Added synced items, alerts, failed/recent bookings, and 30-day counts in bounded queries without `PropertyOtaCredential`.         |
| Owner Channels spec                     | `ChannelController.php` + `ChannelOwnerOverview.php` + `ChannelOwner*Data`                  | Implemented fixed-query owner page (`channels.index`) with zero Channex/error leakage (excludes help-request model out of scope). |
| Certification checklist spec            | `app/Services/Channels/ChannelCertificationChecklist.php`                                   | Added live checklist prop and JSON endpoint distinguishing local checks from unverified staging two-way sync.                     |

## Left out

- `ChannelHelpRequest` and owner/admin help-request workflow — omitted because `PropertyOtaCredential` and OTA login handoff are out of scope under `SEC-02`.
- Channex two-way live staging certification tests (1–13) — staging credentials/property are unavailable here.

## Fixed while porting

| ID or new | Problem                                                                           | Fix                                                                                 | Test                                                    |
| --------- | --------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------------------------------- |
| New       | `StoreChannelConnectionRequest` used invalid `'scalar'` Laravel rule causing 500s | Replaced with explicit `is_scalar` + `mb_strlen <= 255` closure rule                | `tests/Feature/Channels/AdminChannelsTabTest.php`       |
| New       | `ChannelConnectForm` and `ChannexChannelMapper` only excluded `type === 'hidden'` | Also excluded `password` field types and `password`/`secret` param names (`SEC-02`) | `AdminChannelsTabTest.php`, `ChannelConnectionTest.php` |

## Behavior changes

- `ChannelOtaRowData` adds `canImport: bool` and `bookings30d: int`.
- `AdminChannelController::show` now supplies `synced`, `failedBookings`, `alerts`, `recentBookings`, and `certification` alongside `status`, `otas`, and `preview`.

## Frontend contract

| Method and URL                                                                        | Route name                                  | Page component              | Props / Response                                                                                                                        | Permission                                                                 |
| ------------------------------------------------------------------------------------- | ------------------------------------------- | --------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| `GET /admin/channels`                                                                 | `admin.channels.index`                      | `admin/channels/index`      | `channels: OtaChannelData[]`                                                                                                            | `can:admin`                                                                |
| `POST /admin/channels`                                                                | `admin.channels.store`                      | —                           | `{ name, channex_code? }` -> redirect + toast                                                                                           | `can:admin`, `admin.2fa`                                                   |
| `PUT /admin/channels/order`                                                           | `admin.channels.reorder`                    | —                           | `{ order: int[] }` -> redirect + toast                                                                                                  | `can:admin`, `admin.2fa`                                                   |
| `PUT /admin/channels/{ota}`                                                           | `admin.channels.update`                     | —                           | `{ name, channex_code? }` -> redirect + toast                                                                                           | `can:admin`, `admin.2fa`                                                   |
| `PUT /admin/channels/{ota}/active`                                                    | `admin.channels.active.update`              | —                           | `{ active: bool }` -> redirect + toast                                                                                                  | `can:admin`, `admin.2fa`                                                   |
| `GET /admin/properties/{property}/channels`                                           | `admin.properties.channels.show`            | `admin/properties/channels` | `status`, `otas`, `synced`, `failedBookings`, `alerts`, `recentBookings`, `certification`, `preview`                                    | `can:admin`, `channels`                                                    |
| `GET /admin/properties/{property}/channels/certification`                             | `admin.properties.channels.certification`   | —                           | JSON certification checklist                                                                                                            | `can:admin`, `channels`                                                    |
| `POST /admin/properties/{property}/channels/full-refresh`                             | `admin.properties.channels.full-refresh`    | —                           | Redirect + toast                                                                                                                        | `can:admin`, `admin.2fa`, `channels`                                       |
| `POST /admin/properties/{property}/channels/revisions/{revision}/retry`               | `admin.properties.channels.revisions.retry` | —                           | Redirect + toast                                                                                                                        | `can:admin`, `admin.2fa`, `channels`                                       |
| `POST /admin/properties/{property}/channels/alerts/{alert}/resolve`                   | `admin.properties.channels.alerts.resolve`  | —                           | Redirect + toast                                                                                                                        | `can:admin`, `admin.2fa`, `channels`                                       |
| `POST /admin/properties/{property}/channels/connections/{connection}/import-bookings` | `admin.properties.channels.import-bookings` | —                           | Redirect + toast                                                                                                                        | `can:admin`, `admin.2fa`, `channels`                                       |
| `POST /admin/properties/{property}/channels/otas/{ota}/test`                          | `admin.properties.channels.connect.test`    | —                           | JSON `{ ok: bool, message: string }`                                                                                                    | `can:admin`, `admin.2fa`, `channels`                                       |
| `GET /p/{property}/channels`                                                          | `channels.index`                            | `property/channels/index`   | `propertyCode`, `channels: ChannelOwnerOtaData[]`, `capabilities: ChannelPreviewRowData[]`, `recentBookings: ChannelOwnerBookingData[]` | `auth`, `property.access`, `property.live`, `channels`, `can:channel.view` |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}

php artisan test --compact tests/Arch tests/Feature/Channels
{"tool":"pest","result":"passed","tests":56,"passed":56,"assertions":415,"duration_ms":8154}

php artisan test --compact
{"tool":"pest","result":"passed","tests":1082,"passed":1082,"assertions":9642,"duration_ms":178836}

composer audit
No security vulnerability advisories found.
```

## Open

- Channex staging two-way verification (outbound ARI push and inbound test booking through a real Channex staging property and staging API credentials) remains pending until authorized staging credentials and property IDs are provided.
- `npm run types:check` requires Wayfinder-generated TypeScript route files (`resources/js/routes`, `resources/js/actions`), which run in CI (`composer setup` -> `composer ci:check`).
