# Phase 06 slice 2: Prices and restrictions

## Built

- Daily rates schema (`rates`, `rate_occupancy_prices`, `rate_hour_prices`, `rate_plan_child_prices`) with PostgreSQL uniqueness on `(property_id, rate_plan_id, room_type_id, date)` and CHECK constraints.
- Models (`Rate`, `RateOccupancyPrice`, `RateHourPrice`, `RatePlanChildPrice`), factories, and morph map entries.
- `RatesChanged` event implementing `ShouldDispatchAfterCommit` so rolled-back transactions never dispatch events.
- `UpsertRates`, `SaveRates`, `ExtendRates`, and `SaveRatePlanChildPrices` Actions using `BigDecimal` arithmetic and row locking.
- `RatesEndingCheck` service and `AddRatePlanChildPricesForNewAgeGroups` listener on `AgeGroupsSaved`, plus default child-price seeding in `CreateRatePlan`.
- `RatePlanPricingController`, `RatePlanChildPriceController`, Form Requests (`SaveRatesRequest`, `SaveRatePlanChildPricesRequest`), Data DTOs (`RateRestrictionsData`, `RatePlanChildPriceData`, `RatePricingRoomTypeData`), and staff routes.

## Ported from estatell

| estatell file                                                                                      | Roommah file                                    | Change                                                                                                                               |
| -------------------------------------------------------------------------------------------------- | ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `Models/Rate.php`, `RateOccupancyPrice.php`, `RateHourPrice.php`, `RatePlanChildPrice.php`         | `app/Models/Rates/*.php`                        | Added `property_id` on `rates` with unique `(property_id, rate_plan_id, room_type_id, date)`; `strict_types` and `final`.            |
| `Events/RatesChanged.php`                                                                          | `app/Events/Rates/RatesChanged.php`             | Implemented `ShouldDispatchAfterCommit`; removed Channex constant dependency.                                                        |
| `Actions/Rates/UpsertRates.php`                                                                    | `app/Actions/Rates/UpsertRates.php`             | Scoped upserts and lookups by `property_id`; upserts dependent rows atomically.                                                      |
| `Actions/Rates/SaveRates.php`                                                                      | `app/Actions/Rates/SaveRates.php`               | Replaced `(float)` casts with `BigDecimal`; throws `ActionRefused`; locks rate rows; enforces DayUse stop-sell-only and range rules. |
| `Actions/Rates/ExtendRates.php`                                                                    | `app/Actions/Rates/ExtendRates.php`             | Scoped by `property_id`; throws `ActionRefused` on archived/derived plans.                                                           |
| `Actions/Rates/SaveRatePlanChildPrices.php`                                                        | `app/Actions/Rates/SaveRatePlanChildPrices.php` | Replaced `(float)` casts with `BigDecimal`; throws `ActionRefused`; reuses `Catalogues\AgeBandPricing`.                              |
| `Services/Rates/RatesEndingCheck.php`                                                              | `app/Services/Rates/RatesEndingCheck.php`       | Scoped by `property_id`.                                                                                                             |
| `Data/Rates/RateRestrictionsData.php`, `RatePlanChildPriceData.php`, `RatePricingRoomTypeData.php` | `app/Data/Rates/*.php`                          | Added `#[TypeScript]` and `strict_types`.                                                                                            |

## Left out

- Package pricing (`Package` basis checks in `SaveRates`/`ExtendRates`) — phase 23.
- Channel ARI sync listeners for `RatesChanged` — phase 15.

## Fixed while porting

| ID or new | Problem                                                                                                        | Fix                                                                                     | Test                                      |
| --------- | -------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- | ----------------------------------------- |
| New       | `rates` table in estatell had no `property_id` column                                                          | Added `property_id` FK and unique key `(property_id, rate_plan_id, room_type_id, date)` | `tests/Feature/Rates/RatePricingTest.php` |
| New       | SQL three-valued logic in `rate_plan_child_prices_pricing_check` allowed `pricing='percent'` with `value=NULL` | Added explicit `value IS NOT NULL` to `percent` and `fixed` branches                    | `tests/Feature/Rates/RatePricingTest.php` |
| New       | `SaveRates` and `SaveRatePlanChildPrices` used `(float)` casts on money                                        | Replaced with `BigDecimal::of(...)->toScale(2, RoundingMode::HalfUp)`                   | `tests/Feature/Rates/RatePricingTest.php` |
| New       | `RatesChanged` did not implement `ShouldDispatchAfterCommit`                                                   | Added `ShouldDispatchAfterCommit` so rollbacks emit no event                            | `tests/Feature/Rates/RatePricingTest.php` |
| New       | Markdown formatting failure in CI (`vp check`) on slice 1 handoff                                              | Ran `npm run check:fix`                                                                 | Verified with `npm run check`             |

## Behavior changes

- Actions throw `ActionRefused` instead of returning `false`.

## Frontend contract

| Method and URL                                                       | Route name                              | Page component                     | Props (Data class)                                                                                                                       | Permission        |
| -------------------------------------------------------------------- | --------------------------------------- | ---------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{property:code}/settings/rate-plans/{ratePlan}/pricing`      | `settings.rate-plans.pricing.edit`      | `settings/rate-plans/pricing`      | `ratePlan: RatePlanData`, `ratePlanSwitch: RatePlanSwitchData[]`, `roomTypes: RatePricingRoomTypeData[]`, `weekendNights`, `currency`    | `settings.manage` |
| `GET /p/{property:code}/settings/rate-plans/{ratePlan}/child-prices` | `settings.rate-plans.child-prices.edit` | `settings/rate-plans/child-prices` | `ratePlan: RatePlanData`, `ratePlanSwitch: RatePlanSwitchData[]`, `childPrices: RatePlanChildPriceData[]`, `ageBandPricings`, `currency` | `settings.manage` |

| Form route                                    | Fields and rules                                                                                                                                                                                                                                                                                                                                                                                                  | On success                                                      | On refusal                      |
| --------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------- | ------------------------------- |
| `PUT settings.rate-plans.pricing.update`      | `from`, `to` (`Y-m-d`, max 731 days), `room_types[].room_type_id` (linked active room type), `room_types[].days[].weekday` (1–7), `amount` (0+, prohibited on DayUse/derived), `occupancy[]` (`adults` 1..max_adults, `amount` 0+), `hours[]` (`hours` within plan min..max, DayUse only), `restrictions` (`stop_sell`, and for nightly plans `min_stay`, `max_stay`, `closed_to_arrival`, `closed_to_departure`) | Redirect to `pricing.edit` + success toast                      | Validation error or error toast |
| `POST settings.rate-plans.pricing.extend`     | —                                                                                                                                                                                                                                                                                                                                                                                                                 | Redirect back + success toast (or error toast if no prices yet) | Error toast (archived/derived)  |
| `PUT settings.rate-plans.child-prices.update` | `prices[]` covering every property age group (`age_group_id`, `pricing` in `free`/`percent`/`fixed`, `value` 1–100 for percent or 0+ for fixed)                                                                                                                                                                                                                                                                   | Redirect to `child-prices.edit` + success toast                 | Validation error or error toast |

## Results

```text
npm run check
Passed

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors (670/670 files)

php artisan test --compact
Tests: 680 passed (4428 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None.
