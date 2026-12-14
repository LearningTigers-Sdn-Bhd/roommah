# Phase 23 slice 7: Events

## Built

- An event is a bill for people who are not staying. It has one payer (guest or company), dates, a status (Tentative, Confirmed, Completed, Cancelled) and one event folio created with it.
- Create, edit, confirm and cancel. Confirming re-checks every held booking under lock and flips them all or none. Cancelling cancels every booking and reverses posted facility charges once.
- Facility bookings for an event. A Tentative event holds places without blocking others. A Confirmed event takes them.
- The event folio uses the normal folio, payment, discount, city ledger, voucher and invoice code. Closing the folio completes a Confirmed event. Reopening it confirms the event again.
- New permissions `events.view` and `events.manage` for Owner, Manager and Front desk.
- An event has no outlet, order, table or any POS field.

## Ported from estatell

| estatell                                         | Roommah                                                                                  | Change                                                                                           |
| ------------------------------------------------ | ---------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| `Actions/Events/*`                               | `app/Actions/Events`                                                                     | Same lifecycle. Property-scoped locks. Payer guest and company use same-property composite keys. |
| `EventFolioController`, `EventPaymentController` | `Events\EventFolioController`, `EventFolioLifecycleController`, `EventPaymentController` | Reuse main's folio, payment, discount and city ledger actions instead of copying them.           |
| `events` table and folio owner columns           | migrations `070100`, `070200`                                                            | Folio owner is reservation XOR event. A booking folio must have the booking's owner.             |
| `Tests/Feature/Events`                           | `tests/Feature/Events`                                                                   | Ported without POS.                                                                              |

## Core classes touched

| File                                                                                    | Why                                                                                  | Reservation behavior |
| --------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | -------------------- |
| `Folio` model, `FolioType`, `DocumentType`                                              | Event owner, event type and event number                                             | Unchanged            |
| `ReverseLine`, `ApplyDiscount`, `RemoveDiscount`, `RefundPayment`, `WritePaymentLedger` | Activity subject was the reservation, null for an event. Now `Folio::auditSubject()` | Unchanged            |
| `CloseFolio`, `FolioCloseGuard`, `SettleToCityLedger`                                   | Reservation is optional. Unit and scheduled-charge checks skip event folios          | Unchanged            |
| `FolioInvoiceBuilder`, `PaymentReceiptBuilder`, two PDF views                           | Show the event number with the label "Event"                                         | Unchanged            |

## Fixed while porting

| Problem                                            | Fix                                               | Test                                 |
| -------------------------------------------------- | ------------------------------------------------- | ------------------------------------ |
| A folio could belong to a reservation and an event | CHECK constraint and composite foreign keys       | `EventFolioTest`, `EventActionsTest` |
| Two bookings clash on confirm                      | Facilities locked in id order, re-checked in turn | `EventActionsTest`                   |

## Behavior changes

None for reservations. With the Facilities flag off every event route answers 404.

## Frontend contract

Paths are under `/p/{property:code}`. Events share the `facilities` flag.

| Method and path                                           | Route name                                  | Permission                         | Notes                                                                                                                                                                                                                                                                            |
| --------------------------------------------------------- | ------------------------------------------- | ---------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET `/events`                                             | `events.index`                              | `events.view`                      | Page `events/index`.                                                                                                                                                                                                                                                             |
| GET `/events/new`                                         | `events.create`                             | `events.manage`                    | Page `events/create`.                                                                                                                                                                                                                                                            |
| POST `/events`                                            | `events.store`                              | `events.manage`                    | `name`, `payer_type` (`guest`, `company`), `payer_guest_id` or `payer_company_id`, `starts_on`, `ends_on`, `status` (`tentative`, `confirmed`), `notes`.                                                                                                                         |
| GET `/events/{event}`                                     | `events.show`                               | `events.view`                      | Page `events/show`.                                                                                                                                                                                                                                                              |
| PUT `/events/{event}`                                     | `events.update`                             | `events.manage`                    | Same fields except status.                                                                                                                                                                                                                                                       |
| POST `/events/{event}/confirm`, `/cancel`                 | `events.confirm`, `events.cancel`           | `events.manage`                    | No body.                                                                                                                                                                                                                                                                         |
| GET `/events/{event}/bookings`, `/booking-summary`        | `events.bookings`, `events.booking-summary` | `events.view`                      | JSON.                                                                                                                                                                                                                                                                            |
| POST `/events/{event}/facility-bookings`                  | `events.facility-bookings.store`            | `events.manage`, `facilities.book` | `facility_id`, `booking_date`, `starts_at`, `ends_at`, `quantity`, optional `children`, `private`, `unit_amount`, `notes`.                                                                                                                                                       |
| PUT `/events/{event}/facility-bookings/{facilityBooking}` | `events.facility-bookings.update`           | same                               | A posted booking changes only `children` and `notes`.                                                                                                                                                                                                                            |
| `/events/{event}/folios/{folio}/…`                        | `events.folios.*`                           | folio and payment permissions      | `charges`, `lines/{line}/reversal`, `discounts` (+quote, destroy), `city-ledger`, `close`, `reopen`, `void-invoice-and-reopen`, `payments` (+refunds, void), `refund-credit`, `voucher`, `invoice.pdf`, `payments/{payment}/receipt.pdf`; `POST /events/{event}/payments/quote`. |

## Results

- Events: 34 passed (event bookings and event folio included). Facilities: 34. Architecture: 9.
- Core regression: Folio 38, Payments 4, City Ledger 75, Front Desk 39, Reservations 44, Staff 34. All passed.
- Pint dirty and PHPStan passed, zero errors.

## Open

- Not exposed on event folios: tax edit lines, split, credit moves, manual folio, online refund retry. Say if you want them.
- A security deposit payment on an event folio is refused (`deposit_on_unit_only`). An event has no unit folio.
- City ledger settle and void-and-reopen routes for events have no test. They reuse the reservation actions.
