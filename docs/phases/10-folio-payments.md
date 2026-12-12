# Phase 10: Folio operations and payments

Bills, payments, refunds, and the documents guests receive.

## Read

- estatell `docs/13-folio/03` to `08`, `docs/14-payments/01`
- estatell `docs/02-property/05-printing-settings.md`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Folio`, `Services/Folio` (without `SaveOldFolios`, `OldFolioPage`, `PostPosFolioCredit`)
- `Actions/Payments`, `Services/Payments` (without Curlec, which is phase 16)
- `Actions/Meals` is not included

## Tables

`folio_manual_batches`, `print_settings`, `print_setting_taxes`, `property_document_prefix_histories`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                            | Build                                                        |
| --- | -------------------------------- | ------------------------------------------------------------ |
| 1   | Folio page                       | Statement, add charge, reverse, discount, notes.             |
| 2   | Payments and refunds             | Record, refund, void, held payments, deposits, folio credit. |
| 3   | Tax changes                      | Waive tax, add or remove a line tax. Always by reversal.     |
| 4   | Move and split                   | Routing rules, move charges, transfer lines, split.          |
| 5   | Manual folio and opening balance | Batches and one-amount opening balance.                      |
| 6   | Close, invoice, reopen           | Invoice numbers, PDF, void and reopen, print settings.       |

## Watch out

- A refund can never be more than what is left of the payment. Lock the payment row.
- `FolioStatement`, `MoveChargesPreview` and `ManualFolioPreview` are god files.
- Preview and the real action must share one calculation, or they will disagree.
- Build the projected booking-summary total and balance from the folio statement’s posted and scheduled charges, including taxes. Phase 09 documents label the current posted balance separately.
- Invoice numbers have no gaps and are never reused.
- `FolioLock` contract lives here. E-invoice uses it in phase 21.

## Must be tested

- Two refunds at once: the total never passes the payment
- Move and split keep the sum and the tax total
- Reopen then close gives a new number and keeps the old
- Remaining cases from estatell `09-folio-test-cases.md`

## Done when

A stay can be billed, paid, refunded and invoiced. SEC-14 is closed.
