# Phase 04 slice 1: codes and items

## Built

- Transaction codes with immutable history, plus a read-only code list.
- Charge items with create, edit, archive and restore through the `active` field.
- Reorder of active charge items with a property row lock.
- Child prices for per-guest and per-guest-night items, tied to the property's age groups.
- An age-group save adds missing child prices and marks the affected items for review.
- Code and name history records the original before the first change; same-day changes replace one row.
- Money validation uses the property currency decimals; percentages allow at most 2 decimals.
- Current ISO currencies come from `brick/money`. Withdrawn codes such as `DEM` are refused.

## Ported from estatell

| estatell file                                                                                                                 | Roommah file                                               | Change                                                                      |
| ----------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------- | --------------------------------------------------------------------------- |
| `Actions/Catalogues/CreateChargeItem.php`                                                                                     | `app/Actions/Catalogues/CreateChargeItem.php`              | Create takes only name, code and category. No taxes yet.                    |
| `Actions/Catalogues/UpdateChargeItem.php`                                                                                     | `app/Actions/Catalogues/UpdateChargeItem.php`              | No taxes, facilities or transport. Refuses a save that changes nothing.     |
| `Actions/Catalogues/RecordTransactionCodeVersion.php`                                                                         | `app/Actions/Catalogues/RecordTransactionCodeVersion.php`  | Same history rules, typed for `CarbonImmutable`.                            |
| `Actions/Catalogues/ReorderChargeItems.php`                                                                                   | `app/Actions/Catalogues/ReorderChargeItems.php`            | Refuses with `ActionRefused` instead of returning false.                    |
| `Actions/Catalogues/SyncChargeItemChildPrices.php`                                                                            | `app/Actions/Catalogues/SyncChargeItemChildPrices.php`     | Uses `BigDecimal` for values and refuses foreign age groups.                |
| `Models/TransactionCode.php`, `Models/ChargeItem.php`, `Models/ChargeItemChildPrice.php`, `Models/TransactionCodeVersion.php` | `app/Models/Catalogues/`                                   | Grouped by module, plus property relations.                                 |
| `Http/Controllers/Catalogues/ChargeItemController.php`                                                                        | `app/Http/Controllers/Catalogues/ChargeItemController.php` | Lists items and exposes form options only. No page data from estatell's UI. |

## Left out

- Taxes on charge items (`tax_ids`), facility items, transport fares and POS columns arrive in later slices or are out of scope.
- No delete route: archive is `active = false`, as the phase requires.

## Fixed while porting

| ID or new | Problem                                                                                     | Fix                                                                                   | Test                                                |
| --------- | ------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- | --------------------------------------------------- |
| NEW-1     | `IsoCodes::isCurrency()` used the PHP intl list, which still contains withdrawn currencies. | Use `IsoCurrencyProvider` and require `CurrencyType::IsoCurrent`.                     | `tests/Feature/Property/IsoCodesTest.php`           |
| NEW-2     | A direct reorder of archived or foreign ids silently changed nothing.                       | Refuse with a reload message.                                                         | `tests/Feature/Catalogues/ChargeItemTest.php`       |
| NEW-3     | Child price values were cast through float.                                                 | Compare and store `BigDecimal` strings at scale 2.                                    | `tests/Feature/Catalogues/ChargeItemTest.php`       |
| NEW-4     | Age group edits left old child prices without review.                                       | Dispatch `AgeGroupsSaved`; the Catalogues listener fills missing rows and flags them. | `tests/Feature/Catalogues/ChargeItemTest.php`       |
| NEW-5     | A concurrent duplicate code or name could answer 500.                                       | Map PostgreSQL unique violations to a field error.                                    | Covered by validation and database constraint tests |

## Behavior changes

- Changing a charge item's code or name now keeps history; a save with no change writes no activity log.
- Archiving a charge item also archives its transaction code, and a restored item returns at the end of the list.
- Withdrawn currencies such as `DEM` can no longer be chosen.

## Frontend contract

| Method and URL                                              | Route name                           | Page component                 | Props (Data class)                                                                                                                                                                                                                      | Permission        |
| ----------------------------------------------------------- | ------------------------------------ | ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{property:code}/settings/charge-items`              | `catalogues.charge-items.index`      | `catalogues/charge-items`      | `items` (`ChargeItemData[]`), `ageGroups` (`PropertyAgeGroupData[]`), `units`, `categories`, `currency`, `currencyDecimals`                                                                                                             | `settings.manage` |
| `GET /p/{property:code}/settings/transaction-codes`         | `catalogues.transaction-codes.index` | `catalogues/transaction-codes` | `codes` (`TransactionCodeData[]`)                                                                                                                                                                                                       | `settings.manage` |
| `POST /p/{property:code}/settings/charge-items`             | `catalogues.charge-items.store`      | -                              | `name`, `code`, `category`                                                                                                                                                                                                              | `settings.manage` |
| `PUT /p/{property:code}/settings/charge-items/{chargeItem}` | `catalogues.charge-items.update`     | -                              | `name`, `code`, `category`, `description`, `default_amount`, `charging_unit`, `allow_override`, `auto_add`, `auto_add_channels`, `housekeeping_item`, `active`, optional `child_prices[]` (`property_age_group_id`, `pricing`, `value`) | `settings.manage` |
| `PUT /p/{property:code}/settings/charge-items/order`        | `catalogues.charge-items.reorder`    | -                              | `charge_item_ids[]`                                                                                                                                                                                                                     | `settings.manage` |

Form route rules:

| Form route | Fields and rules                                                                                                                                                                                                                                     | On success                                | On refusal                                                   |
| ---------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------- | ------------------------------------------------------------ |
| Create     | `name` required, unique case-insensitive; `code` required, `A-Z0-9_`, max 20, unique; `category` one of the charge item categories                                                                                                                   | Redirect to the list with a success toast | Field errors; a concurrent duplicate is a `code` field error |
| Update     | The create rules plus `active` required; `default_amount` respects the property currency decimals; `charging_unit` is one of the five units; `child_prices` must cover exactly the property age groups; a percent child price needs a default amount | Redirect to the list with a success toast | Field errors; age-group changes ask for a reload             |
| Reorder    | `charge_item_ids` must be exactly the active items in the new order                                                                                                                                                                                  | Redirect to the list with a success toast | Reload message when the list changed                         |

## Results

```text
npm run check:fix
pass: Formatting completed for checked files (1.1s)
pass: Found no warnings or lint errors in 64 files (326ms, 8 threads)

composer ci:check
pint: passed
phpstan: passed, 0 errors
pest: 219 passed, 1555 assertions

composer audit
No security vulnerability advisories found.
```

## Open

- Payment-method surcharge refusal for archiving a charge item is wired in slice 3.
- The frontend pages are not built. The contract above is the backend surface for the owner.
