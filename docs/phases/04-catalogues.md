# Phase 04: Catalogues and taxes

The money vocabulary: what can be charged, taxed and paid.

## Read

- estatell `docs/06-catalogues/01` to `08`
- estatell `docs/02-property/03-seed-property-defaults.md`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Catalogues`, `Services/Catalogues`
- Property default seeding from `Actions/Property`

## Tables

`transaction_codes`, `transaction_code_versions`, `charge_items`, `charge_item_child_prices`, `taxes`, `tax_transaction_code`, `payment_methods`, `discounts`, `discount_transaction_code`, `room_revenue_policies`, `room_revenue_policy_steps`, `property_bank_accounts`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                                     | Build                                                                                                                |
| --- | ----------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| 1   | Codes and items                           | Transaction codes with versions, charge items, child prices.                                                         |
| 2   | Taxes                                     | SST, tourism tax, service charge. Percent and fixed. A pure calculator with table-driven unit tests.                 |
| 3   | Payment methods, discounts, bank accounts | Archive instead of delete once used.                                                                                 |
| 4   | Room revenue and defaults                 | Room revenue and cancellation policy, then seeding of defaults for a new property. Running it twice changes nothing. |

## Watch out

- Rounding decides real money. Keep estatell's rounding mode and order exactly, and test it.
- Tourism tax is per room night for foreign guests. Keep the exemption rules.
- `Services/Catalogues` calls `Rates` for a quote. Pass the value in instead.

## Must be tested

- Tax table: inclusive and exclusive, percent and fixed, tax on tax, zero, rounding at half a sen
- Seeding twice gives the same rows
- A used code cannot be deleted

## Done when

A new property gets working defaults, and tax results match estatell's tests.
