# Phase 09: Reservations

Create, see and change bookings.

## Read

- estatell `docs/12-reservations/` except `12-past-and-migrated-stays` (import parts) and `07-booking-scenarios-seeder`
- estatell `docs/04-notifications/04-guest-emails.md`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Reservations`, `Services/Reservations`
- `Http/Controllers/Reservations`, `Http/Requests/Reservations`
- Property PDF helper in `Services/Property`

## Tables

`reservation_remarks`, `reservation_cancellation_terms`, `reservation_cancellation_term_steps`, `reservation_confirmation_letters`, `confirmation_letter_blocks`, `confirmation_letter_settings`, `booking_summary_settings`, `property_guest_emails`, `reservation_views`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                  | Build                                                                              |
| --- | ---------------------- | ---------------------------------------------------------------------------------- |
| 1   | Booking form           | Quote, pick rooms, guest, source, create. Several rooms in one booking.            |
| 2   | Reservation list       | Filters, sort, counts, saved views, export.                                        |
| 3   | Reservation page       | Units, guests, nights, remarks, sales person, activity.                            |
| 4   | Change a booking       | Add and remove a unit, change guests, night price, add-ons, remarks, company link. |
| 5   | Group and bed bookings | Group name, group changes, dorm beds, day use.                                     |
| 6   | Letters and emails     | Confirmation letter, booking summary PDF, guest emails.                            |
| 7   | Arrival import         | Upload a file, preview, create.                                                    |

## Watch out

- `ReservationDirectory`, `ReservationController`, `StoreBookingRequest` and `UnitActionPreview` are god files. Use the split in `porting-rules.md`.
- The price comes from the server's quote. A changed price needs `reservations.change-price`.
- The list and page are the busiest in the product. Fix the number of queries with a test.
- estatell has six newer saved-view tables (migrations from 2026-12-08). Ask if a simpler saved view is enough before porting all of them.
- Cancel, no-show and date changes are in phase 11.
- Create the shared PDF factory here.

## Must be tested

- Booking a full room type is refused, also when two people try at once
- Every edit is refused on a checked-out or cancelled unit
- List and page query counts do not grow with rows
- The PDF cannot load a remote URL or run script

## Done when

Staff can take, find and change a booking of any shape. SEC-16 is closed.
