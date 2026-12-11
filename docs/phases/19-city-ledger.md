# Phase 19: City ledger and company portal

Companies that book now and pay later.

## Read

- estatell `docs/15-city-ledger/01` to `04`, `06`, `docs/23-company-portal/01`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/CityLedger`, `Services/CityLedger`, `Actions/Portal`, `Services/Portal`
- Payment proof parts of `Actions/Payments`
- Company rate plan parts of `Actions/Rates`

## Tables

`ar_invoices`, `ar_allocations`, `ar_payments`, `agent_payment_reminders`, `company_users`, `company_rate_plans`, `payment_proofs`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                        | Build                                                      |
| --- | ---------------------------- | ---------------------------------------------------------- |
| 1   | Companies                    | Create, bulk create, suspend, credit terms, company rates. |
| 2   | Invoices                     | From a folio, credit note, void, PDF.                      |
| 3   | Payments                     | Receive, allocate, reverse, statements, aging.             |
| 4   | Credit control and reminders | Limits with logged override, payment schedule.             |
| 5   | Company portal               | Invitation, book, cancel, documents, upload payment proof. |

## Watch out

- AR entries follow the same rules as the folio ledger.
- Two bookings at once must not both pass the credit limit.
- A portal user sees only their company, and only prices of plans given to them.
- Payment proofs are private files, checked by content.
- Old-system balances are import work. Skip unless asked.
- Logins use invitations, not temporary passwords.

## Must be tested

- Over-allocation is refused, also at the same moment
- Another company's booking, invoice or slip answers 404
- Aging adds up to the balance

## Done when

A company can book on credit, be invoiced and pay.
