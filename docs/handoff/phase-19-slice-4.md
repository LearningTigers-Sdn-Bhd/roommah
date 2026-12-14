# Phase 19 slice 4: Credit control and reminders

## Built

- Credit limit check when a company booking is created, a unit is added or stay dates change. An allowed user can pass it with a logged reason.
- Payment schedule (deposit and balance) for companies that pay per booking, on the staff reservation page.
- Reminder emails (schedule, due soon, overdue), every 15 minutes, each sent once.
- Payments-due follow-up list.
- Agent payment terms settings page.

## Ported from estatell

| estatell file                          | Roommah file                                   | Change                                               |
| -------------------------------------- | ---------------------------------------------- | ---------------------------------------------------- |
| `SendAgentPaymentReminders`            | `Actions/CityLedger/SendAgentPaymentReminders` | The reminder row is claimed before the email         |
| `AgentPaymentSchedule`                 | `Services/Reservations/AgentPaymentSchedule`   | Counts scheduled charges, not only posted lines      |
| `AgentPaymentTermsController`, request | `AgentPaymentSettingsController`               | Uses `UpdatePropertySettings`, so changes are logged |
| `AgentPaymentsReport`                  | `Services/CityLedger/AgentPaymentsDue`         | A page, not a report                                 |
| `PaymentScheduleData`                  | `Services/Reservations/PaymentScheduleCard`    | A service, shared with the portal                    |

## Left out

Release-rooms action on the due list, CSV and PDF of the list.

## Fixed while porting

| ID or new | Problem                                                                             | Fix                                                   | Test                    |
| --------- | ----------------------------------------------------------------------------------- | ----------------------------------------------------- | ----------------------- |
| new       | No charge is posted before check-in, so no reminder was ever sent before arrival    | Scheduled charges are added to the stage amounts      | `PaymentScheduleTest`   |
| new       | Two runs could both send a reminder                                                 | `insertOrIgnore` claim first, released if send fails  | `PaymentScheduleTest`   |
| new       | Another payer's folio on the booking counted in the company's schedule              | Only folios the booking's company pays                | None                    |
| new       | Booking and unit change locked company and room types in opposite orders (deadlock) | Company first in `CreateBooking`, `CreateReservation` | Existing race test only |

## Behavior changes

- Staff can now be refused when adding a unit or changing dates would pass the company limit.

## Frontend contract

| Method and URL                                       | Route name                         | Page component                     | Props                                                                                               | Permission          |
| ---------------------------------------------------- | ---------------------------------- | ---------------------------------- | --------------------------------------------------------------------------------------------------- | ------------------- |
| GET `/p/{property}/settings/agent-payments`          | `property.settings.agent-payments` | `property/settings/agent-payments` | `terms{agent_deposit_percent, agent_deposit_hours, agent_full_payment_days}`                        | `settings.manage`   |
| GET `/p/{property}/finance/city-ledger/payments-due` | `finance.city-ledger.payments-due` | `city-ledger/payments-due`         | `rows[]{reservation_id, reference, company, arrival, stage, amount_due, due_at, overdue}`, currency | `company.view`      |
| GET reservation page (existing)                      | `reservations.show`                | `reservations/show`                | new `paymentSchedule{deposit_percent, paid, left, stages[]{label, amount, due_at, status}}` or null | `reservations.view` |

`status` is `paid`, `proof`, `due` or `overdue`.

| Form route                                     | Fields and rules                                      | On success | On refusal                                             |
| ---------------------------------------------- | ----------------------------------------------------- | ---------- | ------------------------------------------------------ |
| PUT `settings/agent-payments`                  | percent 1–100, hours 1–8760, days 1–365, all required | Toast      | validation                                             |
| POST add unit, PUT unit dates, PUT group dates | new optional `credit_override_reason` (≤ 500)         | unchanged  | `errors.credit_override_reason` or `errors.company_id` |

## Schema

Foundation commit only. No new migration.

## Results

Recorded in the slice 5 report, which holds the final full run.

## Open

- The due list and the reminder command price each open booking one at a time. Paginate when a property has hundreds.
- No query-count test for the due list, for that reason.
- The reminder email links to `portal.dashboard`, which the portal commit adds.
