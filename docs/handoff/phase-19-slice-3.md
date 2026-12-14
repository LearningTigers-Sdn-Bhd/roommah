# Phase 19 slice 3: Receipts, allocation, reversals, statements and aging

## Built

- Receipts with a shared receipt number, allocation at receipt or later, automatic oldest-first allocation, allocation reversal and receipt void.
- Statement of account (screen and PDF), aging report (screen, CSV, PDF) and receipt PDF.
- A warning when a bank reference was recorded before. It does not block.

## Ported from estatell

| estatell file                                                   | Roommah file            | Change                                             |
| --------------------------------------------------------------- | ----------------------- | -------------------------------------------------- |
| `RecordArPayment`, `AllocateArPayment`, `AutoAllocateArPayment` | `Actions/CityLedger/*`  | A reused key with a changed payload is refused     |
| `ReverseAllocation`, `VoidArPayment`                            | `Actions/CityLedger/*`  | Locks the receipt first, as allocation does        |
| `AgingReport`, `StatementBuilder`                               | `Services/CityLedger/*` | Historical balances use the selected business date |

## Left out

Old-system credit on account, accounting sync.

## Fixed while porting

| ID or new | Problem                                                                        | Fix                                 | Test            |
| --------- | ------------------------------------------------------------------------------ | ----------------------------------- | --------------- |
| new       | A suspended company could not pay its debt                                     | Receipts accept a suspended company | `ArPaymentTest` |
| new       | A receipt could be recorded with no open business date                         | Refused `no_business_date`          | `ArPaymentTest` |
| new       | A receipt or allocation could be reached under another company of the property | Nested ownership checked, 404       | `ArPaymentTest` |
| new       | Repeated invoice ids in one allocation silently kept the last amount           | `distinct` rule                     | None            |
| new       | Reversal locked rows in a different order from allocation                      | Receipt locked first                | None            |

## Behavior changes

None beyond the fixes above.

## Frontend contract

| Method and URL (prefix `/p/{property}/finance/city-ledger`)                                             | Route name (`finance.city-ledger.`)                                               | Page component                    | Props                                                                 | Permission     |
| ------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- | --------------------------------- | --------------------------------------------------------------------- | -------------- |
| GET `companies/{company}/payments`                                                                      | `companies.payments.index`                                                        | `city-ledger/companies/payments`  | company, `ArPaymentRowData[]`, openInvoices, methods, slips, currency | `company.view` |
| GET `companies/{company}/statement?from&to`                                                             | `companies.statement`                                                             | `city-ledger/companies/statement` | company, `StatementData`, currency                                    | `company.view` |
| GET `aging?as_at`                                                                                       | `aging`                                                                           | `city-ledger/aging`               | `AgingReportData`, businessDate, currency                             | `company.view` |
| GET `aging.csv`, `aging.pdf`, `companies/{company}/statement.pdf`, `.../payments/{payment}/receipt.pdf` | `aging.csv`, `aging.pdf`, `companies.statement.pdf`, `companies.payments.receipt` | file                              | none                                                                  | `company.view` |

| Form route                                  | Fields and rules                                                                                         | On success       | On refusal           |
| ------------------------------------------- | -------------------------------------------------------------------------------------------------------- | ---------------- | -------------------- |
| POST `companies/{company}/payments`         | `payment_method_id`, `amount`, `received_on`, `reference`, `notes`, `allocate`, `idempotency_key` (uuid) | Toast            | `errors.payment`     |
| POST `.../payments/reference-check`         | same fields                                                                                              | `{warnings: []}` | validation           |
| POST `.../payments/{payment}/void`          | none, `city-ledger.payment`                                                                              | Toast            | `errors.payment`     |
| POST `.../payments/{payment}/allocations`   | `allocations[]{invoice_id (distinct), amount}`, `city-ledger.allocate`                                   | Toast            | `errors.allocations` |
| POST `.../allocations/{allocation}/reverse` | `reason` (≤ 500), `city-ledger.allocate`                                                                 | Toast            | `errors.allocation`  |

## Schema

`ar_payments` and `ar_allocations` (foundation commit). Balances are never stored.

## Shared files

`routes/web.php`.

## Results

Run on an export of exactly the staged files:

- PHPStan: passed, 0 errors.
- `tests/Feature/CityLedger` and `tests/Arch`: 58 passed.
- `ArConcurrencyTest` uses separate database connections for competing allocations and a repeated key.
- Pint and `npm run check`: passed.

## Open

- See the [portal handoff](phase-19-slice-5.md#audit-of-all-five-slices) for slip review and changes to statement dates and reversals.
- The receipts list and statement are not paged.
