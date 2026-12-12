# Phase 06 slice 5: Rate calendar

## Built

- `RateCalendarService` (`forRange()`, `forPlan()`) building the property-scoped date-range grid in a fixed `O(1)` number of queries across active linked plan/room-type pairs, including restriction-only cells, live derived prices with child restrictions, and day-use lowest hour prices.
- `RateBulkSavedPrices` providing weekday placeholder prices for the bulk rate editor.
- `SaveRateCalendarChanges` and `SaveBulkRates` Actions executing multi-cell and multi-plan saves atomically in `DB::transaction()` so any invalid cell rolls back the entire batch and emits no `RatesChanged` event.
- `RateCalendarController` (`index`, `updateMany`, `extend`, `savedPrices`) and `RateBulkController` (`edit`, `updateOne`, `saveMany`), Form Requests (`RateCalendarRequest`, `RateBulkRequest`, `SaveRateCalendarChangesRequest`, `SaveBulkRatesRequest`), Data DTOs, and staff routes under `/p/{property:code}/rates/calendar`.
- `WeekendNights::isoWeekdays()` helper for calendar weekend column highlighting.

## Ported from estatell

| estatell file                                                                          | Roommah file                                                                      | Change                                                                                                                      |
| -------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| `Services/Rates/RateCalendarService.php`                                               | `app/Services/Rates/RateCalendarService.php`                                      | Scoped `Rate::query()` by `property_id`; omitted `AvailabilityService` (phase 07) and `PackagePrice`/inclusions (phase 23). |
| `Services/Rates/RateBulkSavedPrices.php`                                               | `app/Services/Rates/RateBulkSavedPrices.php`                                      | Scoped `Rate::query()` by `property_id`.                                                                                    |
| `Actions/Rates/SaveRateCalendarChanges.php`, `SaveBulkRates.php`                       | `app/Actions/Rates/*.php`                                                         | Replaced manual `DB::beginTransaction()`/`rollBack()` with `DB::transaction()` and `ActionRefused`.                         |
| `Http/Controllers/Rates/RateCalendarController.php`                                    | `app/Http/Controllers/Rates/RateCalendarController.php`, `RateBulkController.php` | Split into two thin controllers (<= 4 public methods each).                                                                 |
| `Data/Rates/RateCalendar*Data.php`, `RateBulk*Data.php`, `RatePlanSavedPricesData.php` | `app/Data/Rates/*.php`                                                            | Replaced `(float)` comparison in `RateCalendarCellData::forDayUse` with `BigDecimal`; added `#[TypeScript]`.                |

## Left out

- Availability open/sold counts on calendar rows (`AvailabilityService`) — phase 07.
- Package price periods and inclusions popovers — phase 23.
- Channel ARI sync listeners for `RatesChanged` — phase 15.

## Fixed while porting

| ID or new | Problem                                                                                                                | Fix                                                                                                         | Test                                       |
| --------- | ---------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- | ------------------------------------------ |
| New       | `RateCalendarCellData::forDayUse()` used `(float)` casts to find the lowest hour price                                 | Replaced with `BigDecimal::isLessThan()`                                                                    | `tests/Feature/Rates/RateCalendarTest.php` |
| New       | `SaveRateCalendarChanges` and `SaveBulkRates` used manual `beginTransaction`/`rollBack`                                | Replaced with `DB::transaction()` + `ActionRefused` and `RatesChanged implements ShouldDispatchAfterCommit` | `tests/Feature/Rates/RateCalendarTest.php` |
| New       | `SaveRateCalendarChangesRequest` did not prohibit direct `amount`/`occupancy` writes on derived plans at request level | Added `prohibited` rule for derived plans in addition to Action-level refusal                               | `tests/Feature/Rates/RateCalendarTest.php` |
| New       | `RateCalendarService` and `RateBulkSavedPrices` queried `rates` without `property_id`                                  | Added `property_id` filter to all queries                                                                   | `tests/Feature/Rates/RateCalendarTest.php` |

## Behavior changes

- Actions throw `ActionRefused` instead of returning `false`.

## Frontend contract

| Method and URL                                                       | Route name                              | Page component                     | Props (Data class)                                                                                                                                               | Permission        |
| -------------------------------------------------------------------- | --------------------------------------- | ---------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{property:code}/rates/calendar`                              | `rates.calendar`                        | `rates/calendar`                   | `calendar: RateCalendarData`, `currency`, `today`, `weekendDays`, `canManage`                                                                                    | `rates.view`      |
| `GET /p/{property:code}/rates/calendar/bulk`                         | `rates.calendar.bulk`                   | `rates/bulk`                       | `plans: RateBulkPlanData[]`, `ratePlan: RatePlanData\|null`, `roomTypes: RatePricingRoomTypeData[]`, `currency`, `weekendNights`, `today`, `from`, `to`, `saved` | `rates.manage`    |
| `GET /p/{property:code}/settings/rate-plans/{ratePlan}/saved-prices` | `settings.rate-plans.saved-prices.show` | `settings/rate-plans/saved-prices` | `ratePlan: RatePlanData`, `ratePlanSwitch`, `calendar: RatePlanSavedPricesData`, `currency`, `today`                                                             | `settings.manage` |

| Form route                       | Fields and rules                                                                                                                                                  | On success                                   | On refusal                                        |
| -------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------- | ------------------------------------------------- |
| `PUT rates.calendar.changes`     | `changes[]` (1–200 unique plan/room/date entries; `amount`/`occupancy` prohibited on derived & DayUse; `restrictions` omitted = keep, `null` = clear, `0` = zero) | Redirect back + success toast                | Validation error or atomic rollback + error toast |
| `POST rates.calendar.extend`     | —                                                                                                                                                                 | Redirect back + success toast                | Error toast                                       |
| `PUT rates.calendar.bulk.save`   | `from`, `to` (max 731 days), `plans[]` (1–50 non-DayUse plans with linked room types and weekday prices), `restrictions`                                          | Redirect to `rates.calendar` + success toast | Validation error or atomic rollback + error toast |
| `PUT rates.calendar.bulk.update` | Same as `SaveRatesRequest` (single plan, including DayUse)                                                                                                        | Redirect to `rates.calendar` + success toast | Validation error or error toast                   |

## Results

```text
npm run check
Passed

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors (725/725 files)

php artisan test --compact
Tests: 708 passed (4687 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None.
