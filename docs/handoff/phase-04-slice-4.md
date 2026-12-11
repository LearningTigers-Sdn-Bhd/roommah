# Phase 04 slice 4: room revenue, policies, defaults for a new property

## Built

- Fixed `transaction_codes_category_check` in a new migration so every `TransactionCategory` case (including `transport`) is accepted by PostgreSQL.
- Fixed `room_revenue_policies` and `room_revenue_policy_steps` migrations: corrected `room_revenue_policies_mode_fields_check` for paid cancellation policies whose charge lives in steps, added a `property_id` index on steps, and enforced `days_before BETWEEN 0 AND 365`.
- Room revenue Taxes tab, Day use tab, and the four policy tabs (No-show, Cancellation, Early departure, Late check-out), each with show, save, and JSON preview routes.
- `RoomRevenueTaxIds`, `UpdateRoomRevenueTaxes`, `UpdateDayUseTaxes`, and `SaveRoomRevenuePolicy` with row locks, no-op suppression, `ActionRefused` refusals when a policy row or system code is missing, and property-scoped activity logging via `tap()`.
- Pure `PolicyChargeCalculator`, `PolicyChargeInput`, `PolicyChargeNight`, `PolicyCharge`, and `CancellationSteps` with zero queries, zero writes, and estatell's exact two-step `HalfUp` percentage rounding.
- Country-based `CataloguePresets` service and idempotent `SeedCatalogueDefaults` (codes, charge items, payment methods, taxes, discounts, policies) triggered synchronously on `PropertyCreated` via `SeedPropertyCatalogues`.
- `catalogues:seed` Artisan command for seeding one property by code or all properties idempotently.
- Updated `tests/Support/PropertyTestHelper` to seed catalogues on test properties and adjusted slice 1–3 test setup accordingly.
- Recorded `D-023` in `docs/decisions.md` deferring country/currency changes after seeding to onboarding (phase 20).

## Ported from estatell

| estatell file                                                                                         | Roommah file                                                        | Change                                                                                                                            |
| ----------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| `Actions/Catalogues/UpdateRoomRevenueTaxes.php`, `UpdateDayUseTaxes.php`, `SaveRoomRevenuePolicy.php` | `app/Actions/Catalogues/`                                           | `final`, row locks, `ActionRefused` on missing code/policy or disallowed scope, `BigDecimal` normalization, `tap()` `property_id` |
| `Actions/Catalogues/Seed*.php`                                                                        | `app/Actions/Catalogues/Seed*.php` + `SeedCatalogueDefaults.php`    | Single `CataloguePresets` match service instead of per-country classes; plain English stored names without `__()`                 |
| `Services/Catalogues/PolicyChargeCalculator.php`, `CancellationSteps.php`, `PolicyCharge.php`         | `app/Services/Catalogues/`                                          | Pure: accepts `PolicyChargeInput`, never queries reservations/rates/business dates or lazy-loads `steps`                          |
| `Services/Catalogues/RoomRevenueTaxIds.php`, `RoomRevenuePreview.php`, `RoomRevenuePolicyPreview.php` | `app/Services/Catalogues/`                                          | Preloaded tax collection support for constant query counts; Singapore foreign-nationality fallback on policy preview              |
| `Http/Controllers/Catalogues/RoomRevenue*.php`, `Http/Requests/Catalogues/RoomRevenue*.php`           | `app/Http/Controllers/Catalogues/`, `app/Http/Requests/Catalogues/` | `CatalogueRules` currency-decimal and 2-decimal percent rules with `BigDecimal` bounds (no floats)                                |
| `Data/Catalogues/RoomRevenue*.php`                                                                    | `app/Data/Catalogues/`                                              | `final`, `#[TypeScript]`, strict types                                                                                            |
| `Models/RoomRevenuePolicy.php`, `Models/RoomRevenuePolicyStep.php`                                    | `app/Models/Catalogues/`                                            | Grouped by module, `#[Fillable]`, morph map aliases registered                                                                    |

## Left out

- Package nights, day-use policy calculation, saved booking-engine cancellation terms, and `free_until_days` storage (arrive in their own phases).
- `SeedDayUseTaxes` on rate plan creation (arrives with Rate plans).
- Changing a property's country or currency after seeding (deferred to onboarding, `D-023`).
- `TaxCalculator::calculateWithTaxes()` fit previews directly with no changes needed.

## Fixed while porting

| ID or new | Problem                                                                                                  | Fix                                                                                            | Test                                                 |
| --------- | -------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- | ---------------------------------------------------- |
| NEW-1     | `transaction_codes_category_check` omitted `transport`, causing a 500 when creating transport items.     | Added migration replacing the constraint with every `TransactionCategory` case.                | `CatalogueConstraintsTest.php`, `ChargeItemTest.php` |
| NEW-2     | `room_revenue_policies_mode_fields_check` rejected paid cancellations whose charge lives in steps.       | Fixed constraint so `cancellation_revenue` requires NULL own `amount`/`percent` in paid modes. | `RoomRevenueConstraintsTest.php`                     |
| NEW-3     | `room_revenue_policy_steps` lacked a `property_id` index and allowed negative `days_before`.             | Added index on `property_id` and `CHECK (days_before BETWEEN 0 AND 365)`.                      | `RoomRevenueConstraintsTest.php`                     |
| NEW-4     | `RoomRevenuePolicyPreview` hardcoded `SG` as the foreign nationality, colliding on Singapore properties. | Reused `RoomRevenuePreview::foreignNationality()` (`MY` for `SG`, `SG` otherwise).             | `RoomRevenueTest.php`                                |
| NEW-5     | Missing policy row or missing system code threw `ModelNotFoundException` or returned false silently.     | Throw `ActionRefused` with a clear message and next step on show and save.                     | `RoomRevenueTest.php`                                |
| NEW-6     | Seeded names called `__()` via `SystemTransactionCode::label()`, coupling stored data to admin locale.   | Plain English default names in `CataloguePresets::defaultCodeName()`.                          | `CatalogueSeedingTest.php`                           |

## Behavior changes

- Missing room-revenue policy rows or system transaction codes now refuse with `ActionRefused` (toast + redirect on web, 422 JSON on JSON requests) instead of a 404 or silent boolean failure.
- Creating a property through `CreateProperty` now automatically seeds default catalogues in the same transaction.
- `RoomRevenuePolicyPreview` uses `MY` as the foreign guest nationality for Singapore properties instead of `SG`.

## Frontend contract

All routes live under `/p/{property:code}/settings/room-revenue` with middleware `auth`, `property.access`, `can:settings.manage` and `scopeBindings()`.

| Method and URL                                                  | Route name                                 | Page component                    | Props (Data class)                                                                                                                                                                                                          | Permission        |
| --------------------------------------------------------------- | ------------------------------------------ | --------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{property:code}/settings/room-revenue`                  | `catalogues.room-revenue.index`            | `catalogues/room-revenue/index`   | `taxes` (`TaxOptionData[]`), `taxIds` (`int[]`), `preview` (`RoomRevenuePreviewData`), `currency`, `currencyDecimals`                                                                                                       | `settings.manage` |
| `PUT /p/{property:code}/settings/room-revenue`                  | `catalogues.room-revenue.update`           | -                                 | `tax_ids[]`                                                                                                                                                                                                                 | `settings.manage` |
| `POST /p/{property:code}/settings/room-revenue/preview`         | `catalogues.room-revenue.preview`          | -                                 | JSON `RoomRevenuePreviewData`                                                                                                                                                                                               | `settings.manage` |
| `GET /p/{property:code}/settings/room-revenue/day-use`          | `catalogues.room-revenue.day-use.show`     | `catalogues/room-revenue/day-use` | `taxes` (`TaxOptionData[]`), `taxIds` (`int[]`), `preview` (`RoomRevenuePreviewData`), `currency`, `currencyDecimals`                                                                                                       | `settings.manage` |
| `PUT /p/{property:code}/settings/room-revenue/day-use`          | `catalogues.room-revenue.day-use.update`   | -                                 | `tax_ids[]`                                                                                                                                                                                                                 | `settings.manage` |
| `POST /p/{property:code}/settings/room-revenue/day-use/preview` | `catalogues.room-revenue.day-use.preview`  | -                                 | JSON `RoomRevenuePreviewData`                                                                                                                                                                                               | `settings.manage` |
| `GET /p/{property:code}/settings/room-revenue/{tab}`            | `catalogues.room-revenue.policies.show`    | `catalogues/room-revenue/policy`  | `tab`, `policy` (`RoomRevenuePolicyData`), `roomTaxIds` (`int[]`), `taxes` (`TaxOptionData[]`), `preview` (`RoomRevenuePolicyPreviewData`), `currency`, `currencyDecimals`, `chargeModes`, `rateBases`, `scopes`, `locales` | `settings.manage` |
| `PUT /p/{property:code}/settings/room-revenue/{tab}`            | `catalogues.room-revenue.policies.update`  | -                                 | Policy fields below                                                                                                                                                                                                         | `settings.manage` |
| `POST /p/{property:code}/settings/room-revenue/{tab}/preview`   | `catalogues.room-revenue.policies.preview` | -                                 | JSON `RoomRevenuePolicyPreviewData`                                                                                                                                                                                         | `settings.manage` |

`{tab}` binds to `PolicyTab` (`no-show`, `cancellation`, `early-departure`, `late-checkout`); any other segment answers 404.

| Form route                  | Fields and rules                                                                                                                                                                                                                                                                                                                                                                                                                                                          | On success                                                        | On refusal                                                        |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------- | ----------------------------------------------------------------- |
| Room revenue / Day use save | `tax_ids` present array of distinct integers belonging to `taxes.property_id`                                                                                                                                                                                                                                                                                                                                                                                             | Redirect to the tab with a success toast                          | Field errors; missing code refuses with `ActionRefused`           |
| Policy save & preview       | `charge_mode` required (`PolicyChargeMode`); non-cancellation `amount` (0.01–99999999.99, currency decimals) or `percent` (0.01–100, 2 decimals); `percent_basis` for percentage; `applies_to` in `PolicyScope::allowedFor` (auto-filled when single); paid cancellation `steps` (1–20, distinct `days_before` 0–365, `amount` >= 0 or `percent` 0–100); `own_taxes` boolean; `tax_ids` property-scoped when `own_taxes`; `text_en` and `text_ms` required trimmed <= 500 | Redirect to the policy tab with a success toast (or JSON preview) | Field errors; missing policy or code refuses with `ActionRefused` |

## Results

```text
npm run check:fix
pass: Formatting completed for checked files
pass: Found no warnings or lint errors in 64 files

composer ci:check
vp check: All 127 files are correctly formatted
tsc --noEmit: passed
pint: passed
phpstan: passed, 0 errors
pest: 295 passed, 2128 assertions

composer audit
No security vulnerability advisories found.
```

## Open

- Frontend pages (`catalogues/room-revenue/index`, `catalogues/room-revenue/day-use`, `catalogues/room-revenue/policy`) are not built; the contract above is the backend surface for the owner.
- Changing country or currency after seeding is deferred to onboarding (`D-023`).
- Nothing left unverified on the backend once CI passes.
