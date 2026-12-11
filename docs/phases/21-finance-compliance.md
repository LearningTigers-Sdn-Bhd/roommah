# Phase 21: Commissions, e-invoice, webhooks

Platform income, LHDN law, and events for other systems.

## Read

- estatell `docs/30-commission-fees/`, `docs/31-einvoice/01`, `docs/32-webhooks/01`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Commissions`, `Services/Commissions`
- `Actions/EInvoice`, `Services/EInvoice`
- `Actions/Webhooks`, `Services/Webhooks`

## Tables

`commission_entries`, `commission_rates`, `property_commission_periods`, `payout_vouchers`, `e_invoice_submissions`, `e_invoice_submission_folios`, `property_e_invoice_settings`, `webhook_endpoints`, `webhook_endpoint_events`, `webhook_deliveries`, `webhook_delivery_attempts`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                   | Build                                                                              |
| --- | ----------------------- | ---------------------------------------------------------------------------------- |
| 1   | Commissions and payouts | Rates, entries, vouchers, payout page.                                             |
| 2   | E-invoice               | Settings, build, sign, submit, status, cancel, credit note, monthly consolidation. |
| 3   | Webhooks                | Endpoints, signed delivery, retries, log.                                          |

## Watch out

- E-invoice is law. Check the current LHDN MyInvois rules and sandbox. Do not rely on estatell alone.
- Private keys and secrets stay encrypted and never reach the browser or logs.
- A timeout from LHDN is not a failure. Check the status before sending again.
- Remove every POS branch from consolidation.
- Webhook payloads contain only agreed fields, with no identity numbers.

## Must be tested

- A webhook URL resolving to a private address is refused when sending
- Submitting twice sends once
- Commission runs twice, entries once

## Done when

E-invoices pass in the LHDN sandbox. SEC-08 is closed.
