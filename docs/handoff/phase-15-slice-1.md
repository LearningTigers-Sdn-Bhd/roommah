# Phase 15 slice 1: connections and mapping

## Built

- Pennant feature `channel-manager`, off by default. Every channel route answers 404 while it is off.
- `ota_channels` catalogue with the seeded OTAs and the locked Other row.
- `channel_properties`, `channel_connections` (with `unmapped_rate_plan_id`), `channel_room_type_mappings`,
  `channel_rate_plan_mappings` and `channel_ota_mappings`, with their unique indexes and CHECK constraints.
- Channex integration split by resource: HTTP client, structure client, rate plan guard, ARI client, channel API
  client and booking client, behind `ChannelManagerDriver`.
- Capability answer per room type and rate plan pair, structure preview, structure mapping and queued structure sync
  with cached progress.
- Connect an OTA, save its mapping, choose the plan for unmapped OTA rates, activate, pause and disconnect.
- Remove a rate plan or room type from Channex, with a removal blocked alert.
- Archive and unlink guards through contracts owned by Rooms and Rates, so those modules never import Channels.

## Ported from estatell

| estatell file                                                                                     | Roommah file                                           | Change                                                                                          |
| ------------------------------------------------------------------------------------------------- | ------------------------------------------------------ | ----------------------------------------------------------------------------------------------- |
| `Actions/Channels/SyncChannelStructure.php`                                                       | `app/Actions/Channels/SyncChannelStructure.php`        | Split the request body into `ChannelStructureRequest`; first-sync full sync is added in slice 2 |
| `Services/Channels/Channex/ChannexDriver.php`                                                     | `app/Integrations/Channex/*`                           | One client per resource: structure, rate plan guard, ARI, channel API, bookings                 |
| `Services/Channels/ChannelCapability.php`                                                         | `app/Services/Channels/ChannelCapability.php`          | Packages are a later phase, so no flattened package branch                                      |
| `Actions/Channels/ConnectChannel.php`, `SaveChannelMapping.php`, `SetChannelUnmappedRatePlan.php` | same names                                             | Constructor injection; driver injected directly                                                 |
| `Actions/Channels/ActivateChannel.php`, `PauseChannel.php`, `DisconnectChannel.php`               | same names                                             | Constructor injection; `ChannelActionResult`                                                    |
| `Services/Channels/ChannelArchiveGuard.php`                                                       | `app/Services/Channels/ChannelArchiveGuard.php`        | Implements contracts owned by Rates and Rooms                                                   |
| `Actions/Channels/CreateOtaChannel.php` and friends                                               | same names                                             | Actions exist; their admin endpoints come with slice 4                                          |
| `database/seeders/OtaChannelSeeder.php`                                                           | `database/seeders/OtaChannelSeeder.php`                | Same rows; `DatabaseSeeder` runs it                                                             |
| `Http/Middleware/EnsureChannelManagerIsActive.php`                                                | `app/Http/Middleware/EnsureChannelManagerIsActive.php` | Same 404 behavior, alias `channels`                                                             |

## Left out

- `PropertyOtaCredential` and every OTA password field (SEC-02). A connection stores only the Channex adapter payload.
- Native dorm strategy. Beds go one per unit (BedAsUnit); the unverified native dorm mode is not built.
- The automatic structure sync after a staff change (`ChannelStructureChanged` / `AutoSyncChannelStructureJob`). Prices
  and availability still go through the outbox in slice 2; a structural change needs **Sync again**.
- Queued archive removal (`QueueChannelRemoval`, `ChannelRemovalJob`). Archiving an item on Channex is refused until
  the admin removes it on the Channels tab.
- OTA help requests, owner OTA login hand-over, future booking import screen and certification UI (slice 4 adds the
  authorized endpoints the owner builds pages from).
- OTA catalogue admin routes; the actions are built and will be wired with slice 4.

## Fixed while porting

| ID or new | Problem                                                                                                      | Fix                                                                                                                 | Test                                               |
| --------- | ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| SEC-02    | estatell stores OTA extranet logins in `property_ota_credentials`                                            | No credential model, table or field. A connection keeps only the adapter payload; hidden adapter params are dropped | `connecting a channel ... never stores a password` |
| New       | estatell `SyncChannelStructure` saves mapping ids only on a successful sync, so a partial failure loses them | The partial result is saved with status Error and the next run updates instead of duplicating                       | `a sync that stops part-way keeps the ids ...`     |

## Behavior changes

- Archiving a room type or rate plan on the channel manager is refused with a message naming the Channels tab. estatell
  queues the removal and archives after it; Roommah asks the admin to remove it first.
- A per-bed plan on a room type, a non-per-bed plan on a dorm and a day-use plan are skipped with the same reasons as
  estatell. Dorm units are the active beds.

## Frontend contract

| Method and URL                                                                     | Route name                                               | Page component                      | Props (Data class)                                                                                                                                                                                           | Permission                |
| ---------------------------------------------------------------------------------- | -------------------------------------------------------- | ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------- |
| GET `/admin/properties/{property}/channels`                                        | `admin.properties.channels.show`                         | `admin/properties/channels`         | `status: ChannelStatusData`, `otas: ChannelOtaRowData[]`, `preview: {rows: ChannelPreviewRowData[], blockedReason, roomTypeCount, ratePlanCount, skippedCount}`                                              | `can:admin`               |
| POST `/admin/properties/{property}/channels/feature`                               | `admin.properties.channels.feature`                      | -                                   | body `active: boolean`; redirect to the property page                                                                                                                                                        | `can:admin` + `admin.2fa` |
| POST `/admin/properties/{property}/channels/sync`                                  | `admin.properties.channels.sync`                         | -                                   | no body; queues the sync and redirects to the tab                                                                                                                                                            | `can:admin` + `admin.2fa` |
| GET `/admin/properties/{property}/channels/otas/{ota}/connect`                     | `admin.properties.channels.connect`                      | `admin/properties/channels/connect` | `propertyCode`, `ota: {id,name}`, `fields: ChannelConnectFieldData[]`, `values`                                                                                                                              | `can:admin`               |
| POST `/admin/properties/{property}/channels/otas/{ota}/connect`                    | `admin.properties.channels.connect.store`                | -                                   | `input` object of adapter params; redirect to the map page                                                                                                                                                   | `can:admin` + `admin.2fa` |
| GET `/admin/properties/{property}/channels/connections/{connection}/map`           | `admin.properties.channels.mapping`                      | `admin/properties/channels/map`     | `connection: {id,otaName,status,hotelId,unmappedRatePlanId}`, `rows: ChannelMapRowData[]`, `options: ChannelEstatellOptionData[]`, `rateParams: string[]`, `rateTypes`, `unmappedRatePlans: {value,label}[]` | `can:admin`               |
| POST `/admin/properties/{property}/channels/connections/{connection}/map`          | `admin.properties.channels.mapping.save`                 | -                                   | `lines[]` with `rate_plan_mapping_id`, `occupancy`, `ota` (`room code\|rate code`), `is_primary`, `rate_type`; redirect to the map page                                                                      | `can:admin` + `admin.2fa` |
| POST `.../connections/{connection}/activate`                                       | `admin.properties.channels.activate`                     | -                                   | no body                                                                                                                                                                                                      | `can:admin` + `admin.2fa` |
| POST `.../connections/{connection}/pause`                                          | `admin.properties.channels.pause`                        | -                                   | no body                                                                                                                                                                                                      | `can:admin` + `admin.2fa` |
| POST `.../connections/{connection}/disconnect`                                     | `admin.properties.channels.disconnect`                   | -                                   | no body                                                                                                                                                                                                      | `can:admin` + `admin.2fa` |
| POST `.../connections/{connection}/unmapped-rate-plan`                             | `admin.properties.channels.unmapped-rate-plan`           | -                                   | `rate_plan_id` nullable, must belong to the property                                                                                                                                                         | `can:admin` + `admin.2fa` |
| POST `.../connections/{connection}/rate-plans/{ratePlanMapping}/remove`            | `admin.properties.channels.rate-plans.remove`            | -                                   | no body                                                                                                                                                                                                      | `can:admin` + `admin.2fa` |
| POST `.../connections/{connection}/room-types/{roomTypeMapping}/remove`            | `admin.properties.channels.room-types.remove`            | -                                   | no body                                                                                                                                                                                                      | `can:admin` + `admin.2fa` |
| POST `.../connections/{connection}/room-types/{roomTypeMapping}/rate-plans/remove` | `admin.properties.channels.room-types.rate-plans.remove` | -                                   | no body                                                                                                                                                                                                      | `can:admin` + `admin.2fa` |

All failures flash a toast and redirect back. Every channel route answers 404 for a property whose feature is off, and
404 for a connection or mapping of another property.

| Form route    | Fields and rules                                                                                                                                                                                                  | On success               | On refusal                                                                           |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------ | ------------------------------------------------------------------------------------ |
| connect store | `input` required array, max 30; each value scalar, max 255. The mapper keeps only visible adapter params                                                                                                          | toast, redirect to map   | toast (Channex not set up, hotel id missing, OTA refused, duplicate connection)      |
| mapping save  | `lines` present array, max 500; `rate_plan_mapping_id` required and must belong to the connection's channel property; `occupancy` 1–50; `ota` nullable max 100; `is_primary` boolean; `rate_type` nullable max 40 | toast, connection Mapped | toast (line not in this property, duplicate line, OTA line missing, Channex refused) |
| unmapped plan | `rate_plan_id` nullable integer of this property, and must be on Channex                                                                                                                                          | toast                    | toast                                                                                |
| feature       | `active` boolean                                                                                                                                                                                                  | toast                    | -                                                                                    |

## Results

- `vendor/bin/pint --dirty --format agent`: passed.
- `vendor/bin/phpstan analyse --memory-limit=1G`: passed, 0 errors.
- `php artisan test --compact tests/Feature/Channels`: 15 tests, 64 assertions, all passed.
- `composer audit --no-dev`: no security advisories found.

## Open

- Channex staging was not called: no staging key or property is available here. Every provider test uses `Http::fake`.
  The structure sync, connect and mapping payloads follow the staging-documented shapes and still need a real staging run.
- Automatic structure re-sync after a staff edit is not built; see Left out.
- OTA catalogue admin endpoints and the owner page arrive with slice 4.
