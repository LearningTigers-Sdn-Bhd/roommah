# Phase 04 slice 2: taxes

## Built

- Taxes for a property: name, short code, percent or flat rate, inclusive or exclusive, foreign guests only, collect at check-in, can be paid elsewhere, registration number, enabled.
- A custom tax owns an active posting transaction code `TAX_{SHORT_CODE}`. A system tax keeps its posting code.
- The tax list shows what each tax applies to, with room revenue once and no N+1 queries.
- A charge item edit can set its `tax_ids` to taxes of the same property.
- A pure `TaxCalculator` with the same order and rounding as estatell.
- Calculator refusals: `nationality_required` and `inclusive_tax_exceeds_amount`.

## Ported from estatell

| estatell file                                                       | Roommah file                                        | Change                                                                                                                     |
| ------------------------------------------------------------------- | --------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `Services/Catalogues/TaxCalculator.php`                             | `app/Services/Catalogues/TaxCalculator.php`         | Typed with Roommah models and enums. Same order, rounding and refusal codes.                                               |
| `Services/Catalogues/TaxCalculationResult.php`, `CalculatedTax.php` | `app/Services/Catalogues/`                          | Final readonly result classes.                                                                                             |
| `Actions/Catalogues/CreateTax.php`                                  | `app/Actions/Catalogues/CreateTax.php`              | Custom posting code, no `lhdn_tax_type`, logs with `property_id`.                                                          |
| `Actions/Catalogues/UpdateTax.php`                                  | `app/Actions/Catalogues/UpdateTax.php`              | No pivot changes. A no-op save writes no log.                                                                              |
| `Http/Controllers/Catalogues/TaxController.php`                     | `app/Http/Controllers/Catalogues/TaxController.php` | Lists taxes and their applies-to summary. Provides form props only.                                                        |
| `Http/Requests/Catalogues/TaxRequest.php`                           | `app/Http/Requests/Catalogues/TaxRequest.php`       | Drops LHDN fields, checks the property currency decimals and posting-code collision.                                       |
| `Models/Tax.php`                                                    | `app/Models/Catalogues/Tax.php`                     | Grouped by module. Keeps `bed_rate`, `registration_number`, `collect_at_check_in`, `can_be_waived`, `foreign_guests_only`. |

## Left out

- `lhdn_tax_type` and the e-invoice enum are out of scope.
- Tax waivers, waiver notes, dorm bed tax rates and check-in tax rules are later phases.
- No delete route: taxes are disabled with `enabled = false`, and their posting code stays active.

## Fixed while porting

| ID or new | Problem                                                                       | Fix                                                                                    | Test                                                |
| --------- | ----------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- | --------------------------------------------------- |
| NEW-1     | A save that changed nothing still created a code version and an activity row. | Compare dirty fields first and return without writing.                                 | `tests/Feature/Catalogues/TaxTest.php`              |
| NEW-2     | Two properties or a disabled tax could leak into a calculation.               | Refuse foreign taxes, foreign currency and non-positive quantity; skip disabled taxes. | `tests/Feature/Catalogues/TaxCalculatorTest.php`    |
| NEW-3     | A custom tax could take a posting code already used by another tax.           | Validate `TAX_{SHORT_CODE}` against the property's transaction codes.                  | `tests/Feature/Catalogues/TaxTest.php`              |
| NEW-4     | Saving a charge item could attach a tax from another property.                | Validate `tax_ids.*` against `taxes.property_id`.                                      | `tests/Feature/Catalogues/ChargeItemTest.php`       |
| NEW-5     | A concurrent duplicate tax name or code could answer 500.                     | Map PostgreSQL unique violations to a field error.                                     | Covered by validation and database constraint tests |

## Behavior changes

- Saving a tax with no change now writes nothing and shows no toast activity.
- Enabling or disabling a tax never changes its posting code or applies-to links.
- A custom tax short-code change renames its posting code to `TAX_{NEW_CODE}` and records the code history.
- The tax list is sorted enabled first, then by name.

## Frontend contract

| Method and URL                                | Route name                | Page component     | Props (Data class)                                                                                                                                               | Permission        |
| --------------------------------------------- | ------------------------- | ------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{property:code}/settings/taxes`       | `catalogues.taxes.index`  | `catalogues/taxes` | `taxes` (`TaxData[]`), `rateTypes`, `currency`, `currencyDecimals`                                                                                               | `settings.manage` |
| `POST /p/{property:code}/settings/taxes`      | `catalogues.taxes.store`  | -                  | `name`, `code`, `rate_type`, `rate`, `bed_rate`, `is_inclusive`, `foreign_guests_only`, `collect_at_check_in`, `can_be_waived`, `registration_number`, `enabled` | `settings.manage` |
| `PUT /p/{property:code}/settings/taxes/{tax}` | `catalogues.taxes.update` | -                  | The store fields                                                                                                                                                 | `settings.manage` |

The charge item list now also sends `taxOptions` (`TaxOptionData[]`), and each item sends `tax_ids`. The update route accepts optional `tax_ids[]` with `taxes` from the same property.

Form route rules:

| Form route | Fields and rules                                                                                                                                                                                                                                            | On success                                | On refusal                                                   |
| ---------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------- | ------------------------------------------------------------ |
| Create     | `name` required, unique case-insensitive; `code` required, `A-Z0-9_`, max 50, unique, and `TAX_{code}` free; `rate_type` percent or flat; `rate` follows the currency decimals and a percent cannot exceed 100; `bed_rate` only for flat; booleans required | Redirect to the list with a success toast | Field errors; a concurrent duplicate is a `name` field error |
| Update     | The create rules; a system tax may change its short code but keeps its posting code                                                                                                                                                                         | Redirect to the list with a success toast | Field errors; another property's tax answers 404             |

## Results

```text
npm run check:fix
pass: Formatting completed for checked files (1.2s)
pass: Found no warnings or lint errors in 64 files (352ms, 8 threads)

composer ci:check
vp check: All 125 files are correctly formatted
tsc --noEmit: passed
pint: passed
phpstan: passed, 0 errors
pest: 245 passed, 1663 assertions

composer audit
No security vulnerability advisories found.
```

## Open

- Room revenue taxes (the five room codes) are wired in slice 4.
- Charge item tax selection is stored, but the item archive refusal for an active payment-method surcharge comes in slice 3.
- The frontend pages are not built. The contract above is the backend surface for the owner.
