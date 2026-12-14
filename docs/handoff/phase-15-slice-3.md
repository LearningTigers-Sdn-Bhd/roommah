# Phase 15 slice 3: webhooks, revision feed pull, and booking ingestion

## Built

- Signed Channex webhook endpoint (`POST /webhooks/channex`) with `VerifyChannexSignature` supporting current and rotated webhook secrets (`webhook_secret`, `previous_webhook_secret`) and 5-minute replay tolerance, plus `ChannexWebhookController` queuing `PullChannelRevisionsJob` on `booking` events, recording deduplicated `ChannelAlert` rows for alert events, and returning `200` on unknown or feature-disabled properties.
- Revision feed polling and command scheduling: `StoreChannelRevision` (persists `channel_connection_id`, `inserted_at`, `revision_id` idempotency), `PullChannelRevisions` (sorts revisions oldest-first, honors rate-limit retry delays), `PullChannelRevisionsJob` (`ShouldBeUnique`), and `DispatchChannelRevisionPulls` (`channels:pull-revisions`, every 5 minutes in `routes/console.php`).
- Split booking ingestion pipeline:
    - `IngestChannelBooking` + `ApplyChannelBookingRevision` + `AcknowledgeChannelRevision`: locks per-booking revisions, discards stale revisions superseded by newer applied `inserted_at` timestamps without altering reservations while acknowledging cleanly, saves durably before acknowledging, retries only acknowledgement after `processed_at`, and records `BookingNotSaved` alerts on refusal without acknowledging.
    - `CreateChannelReservation`, `PrepareChannelReservation`, `ResolveChannelGuest`, `ModifyChannelReservation`, `CancelChannelReservation`, `EnsureOtaBookingSource`, `PostOtaCollectedPayment`, and `NotifyChannelReservationStaff` (`NotificationType::ChannelBookingReceived`, `ChannelBookingCancelled`).
    - `ChannelRevisionMapper`, `ChannelGuestSanitizer`, `ChannelUnmappedRates`, and `ChannelRevisionRefused` using exact `Brick\Math\BigDecimal` money arithmetic, Dorm `BedAsUnit` multi-guest splitting, OTA support contact stripping, safe guest matching (name + contact), and actionable refusals for unmapped rates without valid fallback plans.
- Narrowly scoped channel-only exceptions (`fromChannel: true`):
    - `ClaimInventory`, `AddUnit`, `UnitNightPricer`, `StayDateChangePlan`, `ChangeUnitDates`, `UnitPartyChangePreview`, and `ChangeUnitParty` allow channel bookings past arrival, rate-plan/occupancy limits, restriction blocks, unquoted fallback nights when an OTA price is provided, and over-capacity inventory, while recording `reservation_units.over_capacity = true` (`2026_12_14_011100_add_over_capacity_to_reservation_units_table`), `reservation.unit_added` over-capacity metadata, and over-capacity flags on staff notifications (keeping `CreateReservation.php` untouched for parallel Phase 16 compatibility).

## Ported from estatell

| estatell file                          | Roommah file                                                                                                                  | Change                                                                                                                             |
| -------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| `VerifyChannexSignature.php`           | `app/Http/Middleware/VerifyChannexSignature.php`                                                                              | Added optional `previous_webhook_secret` rotation support alongside comma-separated candidate signatures.                          |
| `ChannexWebhookController.php`         | `app/Http/Controllers/Webhooks/ChannexWebhookController.php`                                                                  | Strict types, invalid input guards, discovered route in `routes/webhooks.php`.                                                     |
| `StoreChannelRevision.php`             | `app/Actions/Channels/StoreChannelRevision.php`                                                                               | Persists `channel_connection_id` and `inserted_at` from revision attributes.                                                       |
| `PullChannelRevisions.php`             | `app/Actions/Channels/PullChannelRevisions.php` + `Jobs/Channels/PullChannelRevisionsJob`                                     | Injects `ChannelManagerDriver` contract; enforces oldest-first sort by `inserted_at`.                                              |
| `IngestChannelBooking.php`             | `IngestChannelBooking`, `ApplyChannelBookingRevision`, `Create/Modify/CancelChannelReservation`, `AcknowledgeChannelRevision` | Split god action into focused invokable actions; added revision lock, stale `superseded` handling, and `BookingNotSaved` alerting. |
| `ChannelRevisionMapper.php`            | `ChannelRevisionMapper.php` + `ChannelGuestSanitizer.php`                                                                     | Replaced `(float)` money formatting with `BigDecimal`; split guest contact sanitizer to stay under 300 lines.                      |
| `EnsureOtaBookingSource.php`           | `app/Actions/Channels/EnsureOtaBookingSource.php`                                                                             | Placed in `Channels` to respect `ModuleDirectionTest` upward-dependency rules; added `SwatchColor::forOtaChannelCode()`.           |
| `PostOtaCollectedPayment.php`          | `app/Actions/Channels/PostOtaCollectedPayment.php`                                                                            | Adapted to Roommah `NewPaymentData` (`idempotencyKey`, `allowOtaCollected`); kept `OtaPaymentNotPosted` open across ack.           |
| `ChannelBookingReceived` / `Cancelled` | `app/Notifications/Channels/*` + `NotificationType`                                                                           | Adapted to Roommah `PropertyNotification`, `PermissionEnum::ReservationsManage`, and over-capacity warning copy.                   |

## Left out

- Admin/owner HTTP endpoints (alerts resolve, revision retry, full refresh, import future bookings, OTA channels CRUD/reorder, owner channels page) — slice 4.
- `AutoAddOns` channel add-on auto-attachment — deferred because automatic add-on resolution is not yet present in Roommah.

## Fixed while porting

| ID or new | Problem                                                                                   | Fix                                                                                                             | Test                                                     |
| --------- | ----------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------- |
| New       | `ChannelRevisionMapper` formatted money and shares using `(float)` casts                  | Replaced with `Brick\Math\BigDecimal` rounding and exact unscaled integer-cent splitting                        | `tests/Feature/Channels/IngestChannelBookingTest.php`    |
| New       | `PostOtaCollectedPayment` could share alerts with booking ack and resolve prematurely     | Excluded `revision_id` from `OtaPaymentNotPosted` alerts so ack only closes matching `BookingNotSaved` alerts   | `tests/Feature/Channels/PostOtaCollectedPaymentTest.php` |
| New       | Concurrent workers or out-of-order deliveries could apply older revisions over newer ones | Locked booking revisions in transaction and marked older `inserted_at` revisions `superseded = true`            | `tests/Feature/Channels/IngestChannelBookingTest.php`    |
| New       | Over-capacity OTA bookings would be rejected by `ClaimInventory` and never flagged        | Scoped `allowOverCapacity: $fromChannel` on `ClaimInventory`, flagged `over_capacity = true`, logged & notified | `tests/Feature/Channels/IngestChannelBookingTest.php`    |
| New       | `EnsureOtaBookingSource` inside `Reservations` violated `ModuleDirectionTest` (L6 -> L8)  | Moved action into `App\Actions\Channels` and split `ChannelGuestSanitizer` for `FileSizeTest`                   | `tests/Arch/ModuleDirectionTest.php`, `FileSizeTest`     |

## Behavior changes

- `NotificationType` adds `ChannelBookingReceived` and `ChannelBookingCancelled` (`PermissionEnum::ReservationsManage`), updating notification preferences row counts (7 total, 6 manager, 2 front desk).
- `reservation_units` adds `over_capacity` (`boolean`, default `false`) so over-capacity channel bookings are visibly persisted and flagged without weakening non-channel inventory enforcement.

## Frontend contract

| Method and URL           | Route name         | Page component | Props (Data class)  | Permission               |
| ------------------------ | ------------------ | -------------- | ------------------- | ------------------------ |
| `POST /webhooks/channex` | `webhooks.channex` | —              | JSON `{ ok: true }` | `VerifyChannexSignature` |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}

php artisan test --compact tests/Arch tests/Feature/Channels tests/Feature/Reservations
{"tool":"pest","result":"passed","tests":94,"passed":94,"assertions":786,"duration_ms":16834}

composer audit
No security vulnerability advisories found.

npm run check && composer lint:check
pass: All 183 files are correctly formatted
pass: Found no warnings or lint errors in 64 files
{"tool":"pint","result":"passed"}
```

## Open

- Channex live webhook delivery and staging booking revision acknowledgement could not run without staging credentials; verified using HMAC-signed requests, `Http::fake`, and isolated `roommah_phase15_test` PostgreSQL tests.
