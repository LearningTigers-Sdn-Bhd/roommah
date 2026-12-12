# Phase 06 slice 1: Rate plans

## Built

- Rate plans schema (`rate_plans`, `rate_plan_room_types`, `rate_plan_arrival_weekdays`) with PostgreSQL CHECK constraints, partial active-name unique index, Basic Rate backfill for existing properties, and permission sync.
- Rate permissions (`rates.view`, `rates.manage`, `rates.override-restrictions`) added to `PermissionEnum` and `DefaultRoleEnum`.
- Rate plan enums (`PricingBasis`, `RatePlanStatus`, `EarlyDeparturePolicy`, `RateDerivation`, `Weekday`), models (`RatePlan`, `RatePlanArrivalWeekday`), and factory (`RatePlanFactory`).
- Automatic rate coverage seeding on `PropertyCreated` (`SeedRatePlans` + `SeedPropertyRatePlans`) and room-type reconciliation on `RoomTypeRateScopeChanged` (`ReconcileRoomTypeRatePlans` + `ReconcileRoomTypeRatePlansOnChange`).
- Rate plan CRUD, cancellation/early-departure terms, arrival weekdays, room-type linking, archive/restore, and reordering with `Property::lockForUpdate()` concurrency guards and last-plan coverage protection (`RatePlanCoverage`).
- Thin split controllers (`RatePlanController`, `RatePlanStatusController`, `RatePlanRoomTypeController`), Form Requests, Data DTOs, and staff routes under `/p/{property:code}/settings/rate-plans`.

## Ported from estatell

| estatell file                                                                                                   | Roommah file                                                                                                          | Change                                                                                                                                          |
| --------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `Models/RatePlan.php`                                                                                           | `app/Models/Rates/RatePlan.php`                                                                                       | Grouped under `Models/Rates`; omitted package and company columns/relations; `strict_types` and `final`.                                        |
| `Models/RatePlanArrivalWeekday.php`                                                                             | `app/Models/Rates/RatePlanArrivalWeekday.php`                                                                         | Grouped under `Models/Rates`; `strict_types` and `final`.                                                                                       |
| `Enums/PricingBasis.php`, `RatePlanStatus.php`, `EarlyDeparturePolicy.php`, `RateDerivation.php`, `Weekday.php` | `app/Enums/Rates/*.php`                                                                                               | Grouped under `Enums/Rates`; omitted `Package` case (deferred to phase 23); added `#[TypeScript]`.                                              |
| `Services/Rates/RatePlanCoverage.php`                                                                           | `app/Services/Rates/RatePlanCoverage.php`                                                                             | Ported cleanly with `strict_types` and `final`.                                                                                                 |
| `Actions/Rates/SeedRatePlans.php`                                                                               | `app/Actions/Rates/SeedRatePlans.php`                                                                                 | Wired via `SeedPropertyRatePlans` listener on `PropertyCreated`.                                                                                |
| `Actions/Rates/ReconcileRoomTypeRatePlans.php`                                                                  | `app/Actions/Rates/ReconcileRoomTypeRatePlans.php`                                                                    | Wired via `RoomTypeRateScopeChanged` event + `ReconcileRoomTypeRatePlansOnChange` listener to preserve module direction (Rooms L3 -> Rates L4). |
| `Actions/Rates/CreateRatePlan.php`                                                                              | `app/Actions/Rates/CreateRatePlan.php`                                                                                | Throws `ActionRefused` / `ValidationException`; child price seeding added in slice 2.                                                           |
| `Actions/Rates/UpdateRatePlan.php`                                                                              | `app/Actions/Rates/UpdateRatePlan.php`                                                                                | Locks property and plan; supports `early_departure_policy` and `arrival_weekdays` sync atomically.                                              |
| `Actions/Rates/ArchiveRatePlan.php`                                                                             | `app/Actions/Rates/ArchiveRatePlan.php`                                                                               | Throws `ActionRefused`; defers channel and reservation guards to later phases.                                                                  |
| `Actions/Rates/RestoreRatePlan.php`                                                                             | `app/Actions/Rates/RestoreRatePlan.php`                                                                               | Throws `ActionRefused`; checks parent archive and case-insensitive active name collision.                                                       |
| `Actions/Rates/ReorderRatePlans.php`                                                                            | `app/Actions/Rates/ReorderRatePlans.php`                                                                              | Locks property and active plans; throws `ActionRefused` on stale/foreign list, preserving existing order.                                       |
| `Actions/Rates/SyncRatePlanRoomTypes.php`                                                                       | `app/Actions/Rates/SyncRatePlanRoomTypes.php`                                                                         | Locks property and plan; enforces sell unit fit, last-plan coverage, follower and parent checks; defers channel guard.                          |
| `Http/Controllers/Rates/RatePlanController.php`                                                                 | `app/Http/Controllers/Rates/RatePlanController.php`, `RatePlanStatusController.php`, `RatePlanRoomTypeController.php` | Split god controller into 3 thin controllers (<= 4 public methods each).                                                                        |

## Left out

- Package pricing (`Package` basis, `fixed_nights`, `package_unit`, `package_prices`, inclusions, activities, package legs) — phase 23.
- Company plans (`company_access`, `company_rate_plans`, `company_market`) — phase 19.
- Reservation and OTA/channel archive/unlink guards — phases 08 and 15.
- Child price seeding in `CreateRatePlan` — added in slice 2 alongside `rate_plan_child_prices`.

## Fixed while porting

| ID or new | Problem                                                                                                          | Fix                                                                                                                                              | Test                                                                         |
| --------- | ---------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------- |
| New       | `Rooms` (L3) calling `Rates` (L4) directly would violate module direction                                        | Dispatched `RoomTypeRateScopeChanged` event from Rooms actions and reconciled in `App\Listeners\Rates\ReconcileRoomTypeRatePlansOnChange`        | `tests/Arch/ModuleDirectionTest.php`, `tests/Feature/Rates/RatePlanTest.php` |
| New       | Oversized integer IDs (`99999999999999999999`), arrays in text fields, and `1e99999999` amounts could cause 500s | Added route pattern `ratePlan => [0-9]{1,18}`, bounded integer rules, `Input::text`/`optionalText`, and `numeric`/`decimal:0,2`/`max:9999999999` | `tests/Feature/Rates/RatePlanTest.php`                                       |
| New       | `RatePlanData::pricingLabel` used `(float)` cast on `derivation_value` in estatell                               | Replaced with `BigDecimal` formatting                                                                                                            | `tests/Feature/Rates/RatePlanTest.php`                                       |

## Behavior changes

- `UpdateRatePlan` accepts `early_departure_policy` and optional `arrival_weekdays` directly on the plan update endpoint so cancellation terms and arrival weekday rules can be managed on nightly plans as well.
- Actions throw `ActionRefused` (rendered as error toast + redirect on web, or 422 JSON) instead of returning booleans/nulls.

## Frontend contract

| Method and URL                                                     | Route name                            | Page component                   | Props (Data class)                                                                                                                     | Permission        |
| ------------------------------------------------------------------ | ------------------------------------- | -------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{property:code}/settings/rate-plans`                       | `settings.rate-plans.index`           | `settings/rate-plans/index`      | `ratePlans: RatePlanData[]`, `statuses`, `pricingBases`, `derivations`, `roomTypes: NewRatePlanRoomTypeData[]`, `currency`             | `settings.manage` |
| `GET /p/{property:code}/settings/rate-plans/{ratePlan}`            | `settings.rate-plans.edit`            | `settings/rate-plans/edit`       | `ratePlan: RatePlanData`, `ratePlanSwitch: RatePlanSwitchData[]`, `earlyDeparturePolicies`, `weekdays`, `groupRateOptions`, `currency` | `settings.manage` |
| `GET /p/{property:code}/settings/rate-plans/{ratePlan}/room-types` | `settings.rate-plans.room-types.edit` | `settings/rate-plans/room-types` | `ratePlan: RatePlanData`, `ratePlanSwitch: RatePlanSwitchData[]`, `roomTypes: RatePlanRoomTypeChoiceData[]`, `sellUnits`               | `settings.manage` |

| Form route                                  | Fields and rules                                                                                                                                                                                                                                                                                                                       | On success                                                                          | On refusal                                                                        |
| ------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| `POST settings.rate-plans.store`            | `name` (required, string, max 100, unique active per property), `pricing_basis` (enum, `per_bed` gated by `BedRoomTypes`), `day_use_min_hours`/`day_use_max_hours` (1–24, max >= min when `day_use`), `room_type_ids` (optional array of eligible active room type IDs)                                                                | Redirect to `edit` (with room types) or `room-types.edit` (without) + success toast | Validation error or error toast                                                   |
| `PUT settings.rate-plans.update`            | `name`, `description`, `early_departure_policy` (optional enum), `is_complimentary` (optional bool), `arrival_weekdays` (optional array of distinct `Weekday` values), `min_rooms`/`max_rooms` (1–200), `group_rate_plan_id`, basis-specific amounts (`extra_adult_amount`/`extra_child_amount` or `single_supplement`) or `day_use_*` | Redirect to `edit` + success toast                                                  | Validation error or error toast (archived)                                        |
| `PUT settings.rate-plans.room-types.update` | `room_type_ids` (present array of distinct room type IDs)                                                                                                                                                                                                                                                                              | Redirect to `room-types.edit` + success toast                                       | Validation error or error toast (ineligible, last-plan coverage, follower/parent) |
| `PUT settings.rate-plans.reorder`           | `order` (required array of all active plan IDs)                                                                                                                                                                                                                                                                                        | Redirect to `index` + success toast                                                 | Validation error or error toast (stale/foreign order)                             |
| `POST settings.rate-plans.archive`          | —                                                                                                                                                                                                                                                                                                                                      | Redirect back + success toast                                                       | Error toast (already archived, active followers, last-plan coverage)              |
| `POST settings.rate-plans.restore`          | —                                                                                                                                                                                                                                                                                                                                      | Redirect back + success toast                                                       | Error toast (already active, archived parent, duplicate active name)              |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors (644/644 files)

php artisan test --compact
Tests: 673 passed (4338 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None. Reservation and OTA archive/unlink guards are deferred to phases 08 and 15 as planned.
