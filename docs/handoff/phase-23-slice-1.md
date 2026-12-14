# Phase 23 slice 1: Meals

## Built

- Meal periods per property: name, meal type, start, end, active. Staff edit the whole list in one save. Periods are never deleted.
- Pennant flag `meals`, off by default. A platform admin turns it on. First turn-on seeds Breakfast, Lunch and Dinner once. With the flag off every Meals staff route answers 404 and keeps its data.
- `rate_plan_inclusions` table and `RatePlanInclusion` model, so a stay's meal entitlement has a source. No code writes inclusions yet (slice 8).
- `MealEntitlementResolver`: dates and periods a stay is owed, one row per date and period. Every guest gets every meal. Two inclusions for one period never feed a guest twice. Periods switched off later keep the meals of old bookings.
- Daily meal counts: adults, children and total per date and meal period, for a range of up to 31 days. Confirmed, checked-in and checked-out stays count. Cancelled, no-show and day use stays do not.

## Ported from estatell

Branch base `8cab04e`. Worktree `~/.codex/worktrees/roommah-extras/roommah`, branch `feat/meals`, test database `db_roommah_extras_test`.

| estatell file                                                                                                                       | Roommah file                                                                                                                                            | Change                                                                                                                                                                              |
| ----------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Actions/Meals/SaveMealPeriods.php`                                                                                                 | `app/Actions/Meals/SaveMealPeriods.php`                                                                                                                 | Refusals throw `ActionRefused` (409 for a stale list, 422 for an overlap) instead of returning false. Returns false only for "nothing changed". Activity row carries `property_id`. |
| `Actions/Meals/SeedMealPeriods.php`, `Enums/DefaultMealPeriod.php`                                                                  | `app/Actions/Meals/SeedMealPeriods.php`, `app/Enums/Meals/DefaultMealPeriod.php`                                                                        | Seeds on flag turn-on, not on property creation. Inclusion form defaults dropped (no form here).                                                                                    |
| `Services/Meals/MealEntitlementResolver.php`                                                                                        | `app/Services/Meals/MealEntitlementResolver.php`                                                                                                        | Arrival and departure time trimming removed. It needs Boats (slice 3). Rows carry the period name.                                                                                  |
| `Services/Meals/MealCounts.php`, `MealCount.php`                                                                                    | `app/Services/Meals/MealCounts.php`, `app/Data/Meals/MealCountRowData.php`                                                                              | Two queries plus one for period start times, grouped by plan. No `ratePlan.inclusions` per-unit eager load. No Transportation call.                                                 |
| `Services/Meals/MealPeriodOverlap.php`                                                                                              | `app/Services/Meals/MealPeriodOverlap.php`                                                                                                              | Same logic.                                                                                                                                                                         |
| `Http/Requests/Meals/SaveMealPeriodsRequest.php`                                                                                    | `app/Http/Requests/Meals/SaveMealPeriodsRequest.php`                                                                                                    | Period id check uses `Rule::exists` scoped by property. Overlap check moved to the Action only.                                                                                     |
| `Http/Controllers/Meals/MealPeriodController.php`                                                                                   | `app/Http/Controllers/Meals/MealPeriodController.php`                                                                                                   | Added `index` (estatell rendered the page from a settings controller).                                                                                                              |
| `Models/MealPeriod.php`, `Models/RatePlanInclusion.php`, `Enums/MealType.php`, `Enums/InclusionStart.php`, `Enums/InclusionEnd.php` | `app/Models/Meals/MealPeriod.php`, `app/Models/Rates/RatePlanInclusion.php`, `app/Enums/Meals/MealType.php`, `app/Enums/Rates/Inclusion{Start,End}.php` | Moved into module folders. `final`, strict types.                                                                                                                                   |
| migrations `2026_09_30_000113`, `2026_12_09_035829` (meal tables)                                                                   | `2026_12_16_010000_create_meal_periods_table.php`                                                                                                       | One clean create with `meal_type` and its CHECK. No Malaysia backfill (seeding replaces it).                                                                                        |
| migration `2026_09_30_223556`                                                                                                       | `2026_12_16_010100_create_rate_plan_inclusions_table.php`                                                                                               | Adds `property_id` and composite foreign keys, so a plan and a meal period cannot belong to another property.                                                                       |
| `tests/Feature/Meals/*`                                                                                                             | `tests/Unit/Meals/MealEntitlementResolverTest.php`, `tests/Feature/Meals/*`                                                                             | Ported without the time-trimming and POS cases.                                                                                                                                     |

## Left out

- `meal_redemptions` and `MealRedemption`. Only POS meal check-in writes it (`RedeemMeal`, `UndoMealRedemption`). No table created.
- Arrival and departure time trimming of the first and last day. It needs boat times. Add with slice 3.
- `MealPlanLabel` (Reports caller, slice 10), `MealTimeRule` (boat departures, slice 3), `propertyHasMealInclusions` (no caller), `MealInclusionData` input from `ReservationUnit` time columns.
- Inclusion write path (`SaveRatePlanInclusions`, charge allocation). Slice 8. The estatell `rate_plan_inclusions` migration is the only part ported.
- Night audit packet and `GuestNightCounts` meal figures. No such classes exist here yet.
- The estatell December 2026 migrations touching meal tables: only `2026_12_09_035829_add_meal_type_to_meal_periods_table` exists. It is folded into the create migration.

## Fixed while porting

| ID or new | Problem                                                                            | Fix                                                | Test                                                                                 |
| --------- | ---------------------------------------------------------------------------------- | -------------------------------------------------- | ------------------------------------------------------------------------------------ |
| New       | `rate_plan_inclusions.meal_period_id` could point at another property's period     | Composite FK `(meal_period_id, property_id)`       | `MealCountsTest` "database keeps an inclusion's meal period inside its own property" |
| New       | `MealCounts` loaded `ratePlan.inclusions.mealPeriod` for every unit (N+1 per unit) | Inclusions read once per property, grouped by plan | `MealCountsTest` "fixed number of queries"                                           |
| New       | Counts range was unbounded                                                         | 31-day limit, validated                            | `MealCountsTest` range tests                                                         |
| New       | Another property's period id in the save form relied on a closure                  | `Rule::exists` with `property_id`                  | `MealPeriodTest` permission and scope test                                           |
| New       | Page read through a settings controller with no flag gate                          | Own routes behind `meals` middleware               | `MealsFeatureTest`                                                                   |

## Behavior changes

- Periods are seeded when Meals is turned on for a property, not when the property is created. Properties that never use Meals have no periods.
- A stale or overlapping save shows an error toast with the reason. Estatell showed a generic reload message for both.
- A save that changes nothing shows an info toast "Nothing changed." and writes no activity row.
- Meal counts include no arrival or departure time trimming until Boats exists.

## Frontend contract

Staff routes sit behind `auth`, `property.access` and the `meals` flag. Flag off: 404.

| Method and URL                                | Route name                    | Page component          | Props (Data class)                                                                                                                    | Permission        |
| --------------------------------------------- | ----------------------------- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{code}/settings/meal-periods`         | `settings.meal-periods.index` | `settings/meal-periods` | `mealPeriods: MealPeriodData[]`, `mealTypes: {value,label}[]`, `maxPeriods: int`                                                      | `settings.manage` |
| `GET /p/{code}/reports/meal-counts?from=&to=` | `reports.meal-counts`         | `meals/counts`          | `MealCountsData`: `from`, `to`, `rows: MealCountRowData[]` (`date`, `mealPeriodId`, `mealPeriodName`, `adults`, `children`, `guests`) | `reports.view`    |

| Form route                                        | Fields and rules                                                                                                                                                                                                                                                                                    | On success                                                              | On refusal                                                                                                             |
| ------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| `PUT /p/{code}/settings/meal-periods`             | `meal_periods` (array, max 12). Each row: `id` nullable (must be this property's), `name` required max 100, unique ignoring case, `meal_type` in breakfast, lunch, dinner, other, `starts_at` and `ends_at` `H:i` with end after start, `active` boolean. The list must contain every saved period. | Redirect to index, success toast                                        | Field errors for bad rows. Error toast and redirect back for a stale list (409) or an overlap of active periods (422). |
| `POST /admin/properties/{property}/meals/feature` | `active` boolean                                                                                                                                                                                                                                                                                    | Redirect to admin property page, toast. Seeds periods on first turn-on. | 404 for non-admin. Needs admin 2FA.                                                                                    |
| `GET reports/meal-counts` query                   | `from`, `to` `Y-m-d`, `to` not before `from`, at most 31 days. Default today's business date.                                                                                                                                                                                                       | Page                                                                    | 302 back with field errors                                                                                             |

TypeScript types for the new `#[TypeScript]` classes need `php artisan typescript:transform`. `resources/js/types/generated.d.ts` has none of the Owners types either, so it is not committed per slice. [INFERENCE] The owner regenerates it.

## Hooks for later phases

None needed in a core class for slice 1. I did not edit `RatePlan`, `RatePlanController`, rate quote classes or folio posting. `RatePlanInclusion` is a new file under `app/Models/Rates` and `RatePlan` has no `inclusions()` relation yet. Slice 8 must add `RatePlan::inclusions()` in the same change that edits those classes, after phase 19 merges.

## Results

Run on `db_roommah_extras_test` with `APP_ENV=testing`, after the last code edit.

- Pint `--dirty`: passed.
- PHPStan: passed, 0 errors.
- `tests/Unit/Meals`, `tests/Feature/Meals`, `tests/Arch`: 51 passed, 199 assertions.
- `tests/Feature/Rates` and `UnitOwnersFeatureSwitchTest`: 61 passed, 533 assertions (neighbours of the shared `routes/web.php`, `routes/admin.php`, `bootstrap/app.php`).
- `composer audit`: no security vulnerability advisories.
- Leftover grep: only two pre-existing hits in `ArrivalImportRowParser` and `ArrivalImportTest` (cut-list guard and its test).
- Full suite: pending PR CI.

## Open

- Shared files touched, small append-only edits: `routes/web.php`, `routes/admin.php`, `bootstrap/app.php` (middleware alias `meals`). Expect trivial merge conflicts with other branches that append there.
- `docs/README.md` tracker not edited. Auditor owns it.
- Meal counts have no query for housekeeping or kitchen print output. Slice 10 covers reports.
- Not pushed.
