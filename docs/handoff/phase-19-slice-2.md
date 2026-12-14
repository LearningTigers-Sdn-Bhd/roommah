# Phase 19 slice 2: Direct billing, invoices, credit notes and PDFs

## Built

- Settle a company-paid folio to the city ledger: one `DIRECT_BILL` line, folio closed, invoice issued, in one transaction.
- Invoice and credit note list, detail and PDF.
- Credit note, void, and void-and-reopen.
- Group check-out now reports whether the Master folio can settle.

## Ported from estatell

| estatell file                                    | Roommah file                        | Change                                         |
| ------------------------------------------------ | ----------------------------------- | ---------------------------------------------- |
| `SettleToCityLedger`, `CreateArInvoiceFromFolio` | `Actions/CityLedger/*`              | Also refuses while an online refund is pending |
| `IssueCreditNote`, `VoidArInvoice`               | `Actions/CityLedger/*`              | Credit note needs an open business date        |
| Void-and-reopen flow                             | `VoidInvoiceAndReopenFolio`         | Reverses through `ReverseLine`                 |
| Invoice PDF                                      | `pdf/city-ledger-invoice.blade.php` | Printed from a frozen snapshot                 |

## Left out

E-invoicing hooks, old-system (migrated) invoices, bank account and payment note blocks on the PDF.

## Fixed while porting

| ID or new | Problem                                                                    | Fix                                         | Test                     |
| --------- | -------------------------------------------------------------------------- | ------------------------------------------- | ------------------------ |
| new       | A second void-and-reopen collided on its ledger key and failed             | Reversal line keyed to the line it reverses | `SettleToCityLedgerTest` |
| new       | After voiding only the invoice, the city ledger line could not be reversed | `ReverseLine` allows a city ledger line     | `SettleToCityLedgerTest` |
| new       | An issued invoice changed with the company record                          | `ar_invoices.document` snapshot             | `SettleToCityLedgerTest` |
| new       | A pending online refund gave a server error on settle                      | Refused before any write                    | `SettleToCityLedgerTest` |
| new       | A credit note could be issued with no open business date                   | Refused `no_business_date`                  | `SettleToCityLedgerTest` |
| new       | Voiding a credit note needed only the invoice permission                   | Permission follows the document type        | `InvoiceAccessTest`      |
| new       | The invoice list queried once per invoice                                  | Balances read in two queries                | `InvoiceAccessTest`      |

## Behavior changes

- Settling again after a void issues a **new** invoice number. estatell reuses the number. Roommah's `CloseFolio` always issues a fresh one and keeps the history.
- `ReverseLine` accepts a city ledger line on an open folio.

## Frontend contract

| Method and URL (prefix `/p/{property}/finance/city-ledger`) | Route name (`finance.city-ledger.`) | Page component               | Props                                                          | Permission     |
| ----------------------------------------------------------- | ----------------------------------- | ---------------------------- | -------------------------------------------------------------- | -------------- |
| GET `invoices?search&type&status`                           | `invoices.index`                    | `city-ledger/invoices/index` | `ArInvoiceRowData[]`, types, statuses, filters, currency       | `company.view` |
| GET `invoices/{invoice}?credit=1`                           | `invoices.show`                     | `city-ledger/invoices/show`  | `ArInvoiceDetailData`, can-flags, `openCreditDialog`, currency | `company.view` |
| GET `invoices/{invoice}/pdf`                                | `invoices.pdf`                      | PDF                          | none                                                           | `company.view` |

| Form route                                | Fields and rules                                                             | On success              | On refusal       |
| ----------------------------------------- | ---------------------------------------------------------------------------- | ----------------------- | ---------------- |
| POST `reservations.folios.city-ledger`    | none                                                                         | Redirect to the invoice | `errors.folio`   |
| POST `invoices/{invoice}/credit-notes`    | `amount` (2 decimals), `reason` (≤ 500)                                      | Toast                   | `errors.invoice` |
| POST `invoices/{invoice}/void`            | none. Invoice: `city-ledger.invoice`. Credit note: `city-ledger.credit-note` | Toast                   | `errors.invoice` |
| POST `invoices/{invoice}/void-and-reopen` | none, `city-ledger.invoice`                                                  | Toast                   | `errors.invoice` |

## Schema

`ar_invoices.document` (`jsonb`, not null) holds the property, bill-to, lines and hotel payments as issued.

## Shared files

`ReverseLine`, `GroupCheckOutSummaryBuilder`, `routes/staff/folio.php`, `routes/web.php`, `CityLedgerServiceProvider` (binds `FolioLock`; phase 21 e-invoicing will need to combine its own lock with it).

## Results

Run on an export of exactly the staged files:

- PHPStan: passed, 0 errors.
- `tests/Feature/{CityLedger,Folio,FrontDesk}` and `tests/Arch`: 117 passed (116 in one run; the credit-note permission test was corrected and rerun).
- Pint and `npm run check`: passed.

## Audit checks

`ArConcurrencyTest` verified that two simultaneous settlements produce one invoice and one direct bill line. `SettleToCityLedgerTest` verified that a pending online refund leaves the folio open without a new line or invoice.
