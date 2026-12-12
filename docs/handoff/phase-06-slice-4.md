# Phase 06 slice 4: Derived plans and stay discounts

## Built

- `StayDiscountType` enum, `rate_plan_stay_discounts` table with PostgreSQL CHECK constraints, `RatePlanStayDiscount` model, factory, and morph map entry.
- `DerivedRateResolver` (percent half-up per component, fixed amount scaled by basis units consuming `base -> extra -> supplement` with zero floor), `DerivedRatePlans` (one-level parent eligibility and follower guards), `DerivedRatePreview`, and `StayDiscount` (longest qualifying rule, `from_night`, `per_room` vs basis units, zero floor).
- Wired `DerivedRateResolver` and `StayDiscount` into `RateQuoteService` so derived plans price live from their parent and apply their own stay discounts.
- `SaveRatePlanDerivation` (serialized via `Property::lockForUpdate()` to prevent reciprocal cycles, clears own prices while keeping restrictions), `CreateDerivedRatePlan`, `SaveRatePlanStayDiscounts`, and `CopyParentStayDiscounts`.
- `RatePlanDerivationController`, `RatePlanStayDiscountController`, Form Requests, Data DTOs, and staff routes under `/p/{property:code}/settings/rate-plans`.

## Ported from estatell

| estatell file                                                                                                  | Roommah file                                                                        | Change                                                                                                                                   |
| -------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `Models/RatePlanStayDiscount.php`, `Enums/StayDiscountType.php`                                                | `app/Models/Rates/RatePlanStayDiscount.php`, `app/Enums/Rates/StayDiscountType.php` | Grouped under `Rates`; added `#[TypeScript]`, `strict_types`, `final`.                                                                   |
| `Services/Rates/DerivedRateResolver.php`, `DerivedRatePlans.php`, `DerivedRatePreview.php`, `StayDiscount.php` | `app/Services/Rates/*.php`                                                          | Scoped `DerivedRatePreview` by `property_id`; omitted package branches (phase 23).                                                       |
| `Actions/Rates/SaveRatePlanDerivation.php`                                                                     | `app/Actions/Rates/SaveRatePlanDerivation.php`                                      | Replaced `(float)` casts with `BigDecimal`; scoped own-price clearing by `property_id`; throws `ActionRefused`.                          |
| `Actions/Rates/CreateDerivedRatePlan.php`                                                                      | `app/Actions/Rates/CreateDerivedRatePlan.php`                                       | Replaced hand-written `beginTransaction`/`rollBack` with `DB::transaction()`; omitted company access (phase 19); throws `ActionRefused`. |
| `Actions/Rates/SaveRatePlanStayDiscounts.php`, `CopyParentStayDiscounts.php`                                   | `app/Actions/Rates/*.php`                                                           | Replaced `(float)` casts with `BigDecimal`; throws `ActionRefused`.                                                                      |

## Left out

- Derived packages (`Package` basis) — phase 23.
- Company access on derived plans (`company_ids`, `SetRatePlanCompanyAccess`, `AddRatePlanCompanies`) — phase 19.

## Fixed while porting

| ID or new | Problem                                                                                                 | Fix                                                   | Test                                          |
| --------- | ------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- | --------------------------------------------- |
| New       | `SaveRatePlanDerivation` and `SaveRatePlanStayDiscounts` used `(float)` casts on money/percentages      | Replaced with `BigDecimal`                            | `tests/Feature/Rates/DerivedRatePlanTest.php` |
| New       | `CreateDerivedRatePlan` used manual `DB::beginTransaction()`/`rollBack()`                               | Replaced with `DB::transaction()` and `ActionRefused` | `tests/Feature/Rates/DerivedRatePlanTest.php` |
| New       | `DerivedRatePreview` and `SaveRatePlanDerivation::clearOwnPrices` queried `rates` without `property_id` | Added `property_id` filter                            | `tests/Feature/Rates/DerivedRatePlanTest.php` |

## Behavior changes

- Actions throw `ActionRefused` instead of returning `false`/`null`.

## Frontend contract

| Method and URL                                                    | Route name                           | Page component                  | Props (Data class)                                                                                                                  | Permission        |
| ----------------------------------------------------------------- | ------------------------------------ | ------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{property:code}/settings/rate-plans/{ratePlan}/pricing`   | `settings.rate-plans.pricing.edit`   | `settings/rate-plans/pricing`   | Added `derivation: RatePlanDerivationData`                                                                                          | `settings.manage` |
| `GET /p/{property:code}/settings/rate-plans/{ratePlan}/discounts` | `settings.rate-plans.discounts.edit` | `settings/rate-plans/discounts` | `ratePlan: RatePlanData`, `ratePlanSwitch`, `discounts: RatePlanStayDiscountData[]`, `parentDiscounts`, `discountTypes`, `currency` | `settings.manage` |

| Form route                                            | Fields and rules                                                                                                                                       | On success                                   | On refusal                      |
| ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------- | ------------------------------- |
| `PUT settings.rate-plans.pricing.derivation.update`   | `parent_rate_plan_id` (nullable int), `derivation` (`percent`/`amount`), `direction` (`up`/`down`), `value` (`0..9999999999`, `<100` for percent down) | Redirect to `pricing.edit` + success toast   | Validation error or error toast |
| `POST settings.rate-plans.pricing.derivation.preview` | Same as above                                                                                                                                          | JSON `RatePlanDerivationPreviewRowData[]`    | 422                             |
| `POST settings.rate-plans.derived.store`              | `name`, `derivation`, `direction`, `value`, `room_type_ids` (non-empty array)                                                                          | Redirect to `index` + success toast          | Validation error or error toast |
| `POST settings.rate-plans.derived.preview`            | `derivation`, `direction`, `value`                                                                                                                     | JSON `RatePlanDerivationPreviewRowData[]`    | 404 / 422                       |
| `PUT settings.rate-plans.discounts.update`            | `discounts[]` (`min_nights` 2..365 distinct, `discount_type`, `value`, `per_room`, `from_night` 1..min_nights)                                         | Redirect to `discounts.edit` + success toast | Validation error or error toast |
| `POST settings.rate-plans.discounts.copy`             | —                                                                                                                                                      | Redirect to `discounts.edit` + success toast | Error toast                     |

## Results

```text
npm run check
Passed

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors (705/705 files)

php artisan test --compact
Tests: 702 passed (4565 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None.
