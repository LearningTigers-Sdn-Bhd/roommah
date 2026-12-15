# Frontend wave 2: setup

Branch `feat/setup-pages`. Paths below start at `resources/js/` unless stated otherwise.

## Progress

| Slice                        | Status   | Notes                            |
| ---------------------------- | -------- | -------------------------------- |
| 1. Catalogues (8)            | Verified | Build, types, lint and Pint pass |
| 2. Property basics (6)       | Pending  |                                  |
| 3. People and access (3)     | Pending  |                                  |
| 4. Operations (6)            | Pending  |                                  |
| 5. Website, owners, webhooks | Pending  |                                  |
| 6. Account (2)               | Pending  |                                  |

## 1. Catalogues

Pages live under `pages/catalogues/{charge-items,discounts,payment-methods,bank-accounts,transaction-codes}.tsx` and `pages/catalogues/room-revenue/{index,day-use,policy}.tsx`. Shared `CatalogueNav` lives in `components/app/catalogue-nav.tsx`; reusable `useUnsavedChanges` and `useSetupAccess` hooks live in `hooks/`.

- **Props & contracts:**
    - `catalogues/charge-items`: `items`, `ageGroups`, `units`, `categories`, `taxOptions`, `currency`, `currencyDecimals` (`ChargeItemController`). Supports create, full edit (including child age-band prices and tax assignments), keyboard-accessible reorder, and archive (`active: false`).
    - `catalogues/discounts`: `discounts`, `types`, `scopes`, `charges`, `currency`, `currencyDecimals` (`DiscountController`). Supports create, edit, reorder, and archive (`active: false`).
    - `catalogues/payment-methods`: `methods`, `types`, `surchargeTypes`, `chargeItems`, `currency`, `currencyDecimals` (`PaymentMethodController`). Supports create, edit, reorder, and archive (`active: false`); system `old_system` and `online` methods are read-only.
    - `catalogues/bank-accounts`: `accounts` (`BankAccountController`). Supports create, edit, reorder, and archive (`active: false`, never delete).
    - `catalogues/transaction-codes`: `codes` (`TransactionCodeController`). Searchable read-only ledger posting code directory with version history.
    - `catalogues/room-revenue/index` & `day-use`: `taxes`, `taxIds`, `preview`, `currency`, `currencyDecimals` (`RoomRevenueController`, `RoomRevenueDayUseController`). Live server-calculated tax preview; no browser math.
    - `catalogues/room-revenue/policy`: `tab`, `policy`, `roomTaxIds`, `taxes`, `preview`, `currency`, `currencyDecimals`, `chargeModes`, `rateBases`, `scopes`, `locales` (`RoomRevenuePolicyController`). Supports no-show, cancellation (with tiered steps), early departure, and late check-out policies with server preview.
- **Navigation:** Added `Catalogues` entry under Setup in `layouts/staff/nav.ts` (permission `settings.manage`, support-mode read-only) linking to `CatalogueNav`.
- **Backend changes:** None.
- **Not verified:** Browser visual check (light/dark, 390 px / 1366 px) could not run because the local dev server at `http://localhost:8000` is not running.
