# Phase 16: Online payments, API and booking engine

Guests book and pay online.

## Read

- estatell `docs/28-api-access/01`, `04`, `docs/29-booking-engine/01` to `09`, online part of `docs/14-payments/01`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/ApiAccess`, `Services/ApiAccess` (without kiosk and POS)
- `Actions/BookingEngine`, `Services/BookingEngine`
- Curlec parts of `Actions/Payments`, `Services/Payments`, `ProcessCurlecEventJob`, `SendOnlineRefundJob`
- `Http/Controllers/Api/Booking`, `SiteTemplateSeeder`

## Tables

`personal_access_tokens`, `api_idempotency_keys`, `booking_clients`, `booking_holds`, `booking_hold_lines`, `booking_hold_line_children`, `booking_return_addresses`, `gateway_events`, `gateway_payments`, `gateway_refunds`, `gateway_refund_parts`, `property_booking_sites`, `site_templates`, `site_template_slots`, `nearby_places`, `property_nearby_places`, `property_faqs`, `property_info_topics`, `property_transport_details`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice              | Build                                                                |
| --- | ------------------ | -------------------------------------------------------------------- |
| 1   | Online payments    | Curlec orders, signed webhook, test and live modes, refunds, alerts. |
| 2   | API base           | Tokens with abilities, rate limits, idempotency, one error shape.    |
| 3   | Search and content | Properties, room types, calendar, offers.                            |
| 4   | Hold, pay, confirm | Hold a room, pay, become a reservation, expire.                      |
| 5   | Manage booking     | Find, view, cancel, refund.                                          |
| 6   | Settings           | Booking site, content, return addresses.                             |

## Watch out

- The webhook and the browser return can arrive in either order, or twice. Both lead to one booking.
- Paid after the hold expired: book if a room is free, else refund and alert.
- Holds reduce availability. Connect to the place left in phase 08.
- Never trust a price, amount or property from the request.
- Guest details on dead holds are purged.
- Error messages must not reveal whether an email or a booking exists.

## Must be tested

- Webhook sent five times makes one payment
- Same key with another body answers 409
- Unmatched payment raises an alert
- Two guests paying for the last room: one booking, one refund
- A token of one property cannot read another

## Done when

A guest can book, pay and cancel in test mode. SEC-06, SEC-07, SEC-10 and SEC-19 are closed.
