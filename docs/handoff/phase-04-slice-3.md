# Phase 04 slice 3: payment methods, discounts, bank accounts

## Built

- Payment methods: add Cash, Card, Bank transfer or E-wallet; each gets its own payment transaction code. Type never changes. Names and codes are unique within the property.
- Seeded and other system methods can be renamed, reordered, activated and configured. The system Online and Old system methods stay hidden and their update route answers 404.
- Surcharges: none, fixed or percent. Fixed and percent need a positive value and an active charge item from the same property. Percent is capped at 100.
- Discounts: percent, fixed or open; each owns an adjustment transaction code. Percent is 1–100 with no override, fixed is positive and follows the property currency, open stores no value and always allows an override.
- Selected discounts need at least one non-tax charge code from the property. Room-only and all-charges discounts store no selected codes.
- Bank accounts: add, edit, reorder, turn off, turn on and soft delete. Available accounts come first. A reactivated account returns at the end.
- Bank account numbers are unique after removing spaces and hyphens, ignoring case. SWIFT codes are upper case and 8 or 11 characters. Logs keep only the last four digits.
- Renaming a payment method or discount renames its code and records the code history. Archiving mirrors the code. Reactivation returns the row at the end of the active list.
- No change writes no activity row and no code version.

## Ported from estatell

| estatell file                                                                                                    | Roommah file                       | Change                                                                                                        |
| ---------------------------------------------------------------------------------------------------------------- | ---------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `Actions/Catalogues/CreatePaymentMethod.php`, `UpdatePaymentMethod.php`, `ReorderPaymentMethods.php`             | `app/Actions/Catalogues/`          | Typed refusal with `ActionRefused`; hidden types excluded from the active order; activity gets `property_id`. |
| `Actions/Catalogues/CreateDiscount.php`, `UpdateDiscount.php`, `ReorderDiscounts.php`                            | `app/Actions/Catalogues/`          | Same code ownership and pricing rules; refusals are `ActionRefused`; selected-code comparison is sorted.      |
| `Actions/Catalogues/CreateBankAccount.php`, `UpdateBankAccount.php`, `DeleteBankAccount.php`                     | `app/Actions/Catalogues/`          | Delete is a soft delete without the payments module check; logs mask the number.                              |
| `Http/Controllers/Catalogues/PaymentMethodController.php`, `DiscountController.php`, `BankAccountController.php` | `app/Http/Controllers/Catalogues/` | List props only, with eager loading. No delete routes except bank accounts.                                   |
| `Http/Requests/Catalogues/PaymentMethodRequest.php`, `DiscountRequest.php`, `BankAccountRequest.php`             | `app/Http/Requests/Catalogues/`    | Property-scoped checks; currency decimals; normalized account-number comparison.                              |
| `Models/PaymentMethod.php`, `Discount.php`, `PropertyBankAccount.php`                                            | `app/Models/Catalogues/`           | Grouped by module, `final`, typed enums, no business logic.                                                   |

## Left out

- Payment recording and surcharge posting are later phases.
- OTA ingestion and city-ledger invoice creation are later phases.
- Bank-account delete refusal while an open payment proof names it needs `payment_proofs`, which is later. For now delete always soft deletes.
- No delete route for payment methods or discounts: they are archived with `active = false`.

## Fixed while porting

| ID or new | Problem                                                                                                 | Fix                                                                   | Test                                                                                        |
| --------- | ------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| NEW-1     | Estatell returned `null`/`false` from actions for expected refusals, which the controller could ignore. | Throw `ActionRefused` with a next step.                               | `tests/Feature/Catalogues/PaymentMethodTest.php`, `DiscountTest.php`, `BankAccountTest.php` |
| NEW-2     | A payment method or discount code could be reordered behind hidden or archived rows.                    | Reorder requires exactly the visible active rows.                     | `tests/Feature/Catalogues/PaymentMethodTest.php`, `DiscountTest.php`, `BankAccountTest.php` |
| NEW-3     | Bank account comparison used the stored spacing, so the same number could be added twice.               | Compare and index after removing spaces and hyphens, ignoring case.   | `tests/Feature/Catalogues/BankAccountTest.php`, `CatalogueConstraintsTest.php`              |
| NEW-4     | Bank account logs could expose the full number.                                                         | Store only `account_number_last_four`, or masked before/after values. | `tests/Feature/Catalogues/BankAccountTest.php`                                              |
| NEW-5     | A concurrent duplicate payment method or discount could answer 500.                                     | Map PostgreSQL unique violations to a field error.                    | `tests/Feature/Catalogues/PaymentMethodTest.php`, `DiscountTest.php`                        |
| NEW-6     | The Online system method could be edited from Settings even though it is system only.                   | Hide Online and Old system from the list and answer 404 on update.    | `tests/Feature/Catalogues/PaymentMethodTest.php`                                            |

## Behavior changes

- Payment method and discount refusals now show a clear toast instead of failing silently.
- Reorder rejects a stale list instead of ignoring unknown ids.
- A bank account number can be reused after the account is soft deleted.
- Bank account activity rows no longer contain the full number.
- The system Online method is hidden from Settings and cannot be updated there.

## Frontend contract

| Method and URL                                                    | Route name                           | Page component               | Props (Data class)                                                                                                                     | Permission        |
| ----------------------------------------------------------------- | ------------------------------------ | ---------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{property:code}/settings/payment-methods`                 | `catalogues.payment-methods.index`   | `catalogues/payment-methods` | `methods` (`PaymentMethodData[]`), `types`, `surchargeTypes`, `chargeItems` (`ChargeItemOptionData[]`), `currency`, `currencyDecimals` | `settings.manage` |
| `POST /p/{property:code}/settings/payment-methods`                | `catalogues.payment-methods.store`   | -                            | `name`, `code`, `type`, `surcharge_type`, `surcharge_value`, `surcharge_charge_item_id`, `requires_reference`, `active`                | `settings.manage` |
| `PUT /p/{property:code}/settings/payment-methods/order`           | `catalogues.payment-methods.reorder` | -                            | `payment_method_ids`                                                                                                                   | `settings.manage` |
| `PUT /p/{property:code}/settings/payment-methods/{paymentMethod}` | `catalogues.payment-methods.update`  | -                            | Store fields; `type` is ignored                                                                                                        | `settings.manage` |
| `GET /p/{property:code}/settings/discounts`                       | `catalogues.discounts.index`         | `catalogues/discounts`       | `discounts` (`DiscountData[]`), `types`, `scopes`, `charges` (`TransactionCodeOptionData[]`), `currency`, `currencyDecimals`           | `settings.manage` |
| `POST /p/{property:code}/settings/discounts`                      | `catalogues.discounts.store`         | -                            | `name`, `code`, `type`, `value`, `allow_override`, `scope`, `transaction_code_ids`, `active`                                           | `settings.manage` |
| `PUT /p/{property:code}/settings/discounts/order`                 | `catalogues.discounts.reorder`       | -                            | `discount_ids`                                                                                                                         | `settings.manage` |
| `PUT /p/{property:code}/settings/discounts/{discount}`            | `catalogues.discounts.update`        | -                            | Store fields                                                                                                                           | `settings.manage` |
| `GET /p/{property:code}/settings/bank-accounts`                   | `catalogues.bank-accounts.index`     | `catalogues/bank-accounts`   | `accounts` (`BankAccountData[]`)                                                                                                       | `settings.manage` |
| `POST /p/{property:code}/settings/bank-accounts`                  | `catalogues.bank-accounts.store`     | -                            | `bank_name`, `account_name`, `account_number`, `swift_code`, `active`                                                                  | `settings.manage` |
| `PUT /p/{property:code}/settings/bank-accounts/order`             | `catalogues.bank-accounts.reorder`   | -                            | `bank_account_ids`                                                                                                                     | `settings.manage` |
| `PUT /p/{property:code}/settings/bank-accounts/{bankAccount}`     | `catalogues.bank-accounts.update`    | -                            | Store fields                                                                                                                           | `settings.manage` |
| `DELETE /p/{property:code}/settings/bank-accounts/{bankAccount}`  | `catalogues.bank-accounts.destroy`   | -                            | -                                                                                                                                      | `settings.manage` |

Form route rules:

| Form route                 | Fields and rules                                                                                                                                                                                                                                                                                                                       | On success                                | On refusal                                                                                                  |
| -------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Payment create             | `name` required and unique ignoring case; `code` required `A-Z0-9_`, max 20, unique; `type` one of Cash, Card, Bank transfer, E-wallet; `surcharge_type` required; fixed/percent value positive, fixed follows currency decimals, percent at most 2 decimals and 100; charge item active and from the property; booleans required      | Redirect to the list with a success toast | Field errors; a concurrent duplicate is a field error; another property's charge item is a validation error |
| Payment update             | Same fields; `type` is ignored; another property or a hidden Online method answers 404                                                                                                                                                                                                                                                 | Redirect with a success toast             | Field errors                                                                                                |
| Discount create/update     | `name` required and unique ignoring case; `code` required, unique; `type` percent, fixed or open; percent 1–100 with at most 2 decimals and no override; fixed positive with currency decimals; open stores null and overrides; `scope` required; Selected needs at least one non-tax charge code from the property; booleans required | Redirect with a success toast             | Field errors; another property's discount or code answers 404 or a field error                              |
| Bank account create/update | Names required and trimmed; number required, unique after removing spaces and hyphens; SWIFT optional, upper case, 8 or 11 characters; `active` required                                                                                                                                                                               | Redirect with a success toast             | Field errors; another property's account answers 404                                                        |
| Reorders                   | The ids must be exactly the visible active rows                                                                                                                                                                                                                                                                                        | Redirect with a success toast             | A stale list shows the reload message                                                                       |

## Results

```text
npm run check:fix
pass: Formatting completed for checked files (1.0s)
pass: Found no warnings or lint errors in 64 files (288ms, 8 threads)

composer ci:check
vp check: All 126 files are correctly formatted
tsc --noEmit: passed
pint: passed
phpstan: passed, 0 errors
pest: 272 passed, 1862 assertions

composer audit
No security vulnerability advisories found.
```

## Open

- Delete refusal for a bank account with an open payment proof waits for `payment_proofs`.
- Surcharge posting waits for the payments module.
- The frontend pages are not built. The contract above is the backend surface for the owner.
