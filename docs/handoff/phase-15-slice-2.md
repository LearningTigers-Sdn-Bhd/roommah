# Phase 15 slice 2: structure resync, ARI outbox, flushing and full sync

## Built

- Fixed Slice 1 omissions: automatic debounced structure sync after staff edits (`RoomTypeStructureChanged`, `RatePlanStructureChanged`, `ScheduleChannelStructureSync`, `ScheduleChannelStructureSyncListener`, `AutoSyncChannelStructureJob`, `ChannelSyncProgress::isWaiting`, `ChannelStatusData::$syncWaiting`), plus `SyncChannelStructure` queuing the 500-day full sync on first sync and 500-day pair refreshes when pairs are added or change `sell_mode` or external ID.
- Moved channel driver/guard bindings, morph map entries and route patterns into `ChannelServiceProvider` so `AppServiceProvider` and `Property` stay within the 300-line architecture limit.
- Added `batch_token` and `claimed_at` claim tracking to `channel_ari_changes` (`2026_12_14_011000_add_batch_claim_to_channel_ari_changes_table`) so concurrent writes never merge into an in-flight batch and older workers never mark newer changes as sent.
- Wired synchronous domain events inside the originating database transactions: `RatesChanged` (including batch event collection in `SaveRateCalendarChanges` and `SaveBulkRates`), `RoomInventoryChanged` across room, bed and room-block writers, `ReservationChanged` across overnight unit creation, removal, cancellation, no-show, reinstatement, date changes, early departure, room-type moves and day-use checkout, and `InventoryChanged` (shared Phase 16 contract).
- `RecordChannelAriChange` and `RecordChannelAriChangeListener` record clamped 500-day outbox lines in the same transaction, merge overlapping/touching unclaimed ranges, include derived plans on parent changes, and queue `FlushChannelAriJob` after commit only when `Synced`.
- `ChannelAriValues`, `ChannelAriPayloadBuilder`, `FlushChannelAri`, `FlushChannelAriJob`, `QueueChannelFullSync`, `QueueChannelPairRefresh` and `DispatchChannelFullSyncs` (`channels:full-sync`, scheduled daily at 03:00 `Asia/Kuala_Lumpur`): compute live availability and rates/restrictions at send time, compress consecutive equal dates, respect mapped `sell_mode`, send bounded `/restrictions` and `/availability` batches, honour `Retry-After` and exponential backoff up to 15 minutes on `429`/5xx/timeouts, isolate `422`/warning refusals until full sync, and enforce 24-hour admin / 12-hour nightly full-sync intervals.

## Ported from estatell

| estatell file                                   | Roommah file                                            | Change                                                                                                                                      |
| ----------------------------------------------- | ------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| `Events/ChannelStructureChanged.php`            | `app/Events/{Rooms,Rates}/*StructureChanged.php`        | Split into L3 `RoomTypeStructureChanged` and L4 `RatePlanStructureChanged` fired by Actions instead of `AppServiceProvider` model hooks.    |
| `Actions/Channels/ScheduleChannelStructureSync` | `app/Actions/Channels/ScheduleChannelStructureSync.php` | Invoked via discovered `ScheduleChannelStructureSyncListener`.                                                                              |
| `Jobs/AutoSyncChannelStructureJob.php`          | `app/Jobs/Channels/AutoSyncChannelStructureJob.php`     | `final`, strict types, constructor injection.                                                                                               |
| `Actions/Channels/RecordChannelAriChange.php`   | `app/Actions/Channels/RecordChannelAriChange.php`       | Handles `RatesChanged`, `InventoryChanged`, `ReservationChanged` and `RoomInventoryChanged`; locks and skips claimed batches.               |
| `Services/Channels/ChannelAriValues.php`        | `app/Services/Channels/ChannelAriValues.php`            | Constructor-injected pricing strategies (`PerRoomPricing`, `PerGuestPricing`, `PerBedPricing`); omits packages (phase 23); checks weekdays. |
| `Actions/Channels/FlushChannelAri.php`          | `FlushChannelAri.php` + `ChannelAriPayloadBuilder.php`  | Split payload building into `ChannelAriPayloadBuilder`; added batch claim tokens and 8 MB chunking.                                         |
| `Jobs/FlushChannelAriJob.php`                   | `app/Jobs/Channels/FlushChannelAriJob.php`              | `final`, strict types, `ShouldBeUniqueUntilProcessing` and `WithoutOverlapping`.                                                            |
| `Actions/Channels/QueueChannelFullSync.php`     | `app/Actions/Channels/QueueChannelFullSync.php`         | Same 24h admin and 12h nightly limits.                                                                                                      |
| `Actions/Channels/QueueChannelPairRefresh.php`  | `app/Actions/Channels/QueueChannelPairRefresh.php`      | Dispatches `FlushChannelAriJob` after commit.                                                                                               |
| `Console/Commands/DispatchChannelFullSyncs.php` | `app/Console/Commands/DispatchChannelFullSyncs.php`     | `final`, checks `ChannelManager` feature per property, staggers by 5s.                                                                      |

## Left out

- Package pricing (`Package` basis in `ChannelAriValues`) — packages arrive in phase 23.
- Hold source writers for `InventoryChanged` — phase 16 owns `HoldSource` transitions while Phase 15 consumes `InventoryChanged` independently.
- Admin full-refresh, pause and retry HTTP endpoints — slice 4.

## Fixed while porting

| ID or new | Problem                                                                                                          | Fix                                                                                                                         | Test                                                                                |
| --------- | ---------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| New       | `FlushChannelAri` in estatell marks all initially queried rows sent even if modified/merged during HTTP delivery | Added `batch_token`/`claimed_at` claiming; `RecordChannelAriChange` inserts a new unclaimed row and old batches skip others | `tests/Feature/Channels/FlushChannelAriTest.php`                                    |
| New       | `Rooms` (L3) importing `InventoryChanged` (L4) or `Channels` (L8) violates module direction                      | Introduced L3 `RoomInventoryChanged` and `RoomTypeStructureChanged` consumed by L8 listeners                                | `tests/Arch/ModuleDirectionTest.php`, `tests/Feature/Channels/ChannelAriOutboxTest` |
| New       | Synchronous `RatesChanged` fired mid-batch inside `SaveRateCalendarChanges`/`SaveBulkRates` before later refusal | Deferred event dispatch via collector closure until end of batch transaction                                                | `tests/Feature/Rates/RateCalendarTest.php`                                          |
| New       | Slice 1 pushed `Property.php` (311 lines) and `AppServiceProvider.php` (305 lines) past the 300-line arch limit  | Moved channel bindings/morph map/route patterns to `ChannelServiceProvider`; removed dead `Property::channelConnections()`  | `tests/Arch/FileSizeTest.php`                                                       |

## Behavior changes

- `ChannelStatusData` adds `syncWaiting: bool` so the admin Channels tab can display pending debounced structure syncs.
- Arrival weekday restrictions on any rate plan close disallowed arrival days via `closed_to_arrival: true` in `ChannelAriValues`.

## Frontend contract

| Method and URL                              | Route name                       | Page component              | Props (Data class)                                     | Permission  |
| ------------------------------------------- | -------------------------------- | --------------------------- | ------------------------------------------------------ | ----------- |
| `GET /admin/properties/{property}/channels` | `admin.properties.channels.show` | `admin/properties/channels` | `status: ChannelStatusData` (adds `syncWaiting: bool`) | `can:admin` |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}

php artisan test --compact tests/Arch tests/Feature/Channels
{"tool":"pest","result":"passed","tests":41,"passed":41,"assertions":189,"duration_ms":6553}

php artisan test --compact
{"tool":"pest","result":"passed","tests":1067,"passed":1067,"assertions":9416,"duration_ms":400654}

composer audit
No security vulnerability advisories found.
```

## Open

- Channex staging API was not called because staging credentials/property are unavailable here; all ARI pushes and rate-limit responses were verified with `Http::fake` and isolated `roommah_phase15_test` PostgreSQL tests.
- Phase 16 hold creation, expiry, cancellation and conversion integration with `InventoryChanged` will be verified after integration.
