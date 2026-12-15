# Phase 23 slice 9 — Package selling

## What changed

Staff can quote a party, book a fixed itinerary, move a stay, cancel it and book a day tour. Each lodge has its own reservation. A partner receives complimentary nights. Third-party hotel dates are itinerary records. Booking failures roll back all stays.

## Ported from estatell

At 352deaf75, CreatePackageBooking and PackagePriceQuote map to BookPackage, PackageQuote and PackageItinerary. BookTour uses the reservation and event facility actions. NightChargeQuote sends each inclusion through the existing tax and posting pipeline.

## Left out

No frontend, manual price overrides, new hotel guest editor or automatic inter-lodge transfers. Use existing transport routes, facility posting and cancellation. The phase does not add POS.

## Fixed while porting

PackageBookingTest covers denied access, another property, a failed activity after creating the stay, a zero-priced partner stay, moved activities and duplicate charges and reversals. A disabled package route returns 404. Each partner must be in the seller's group and accessible with reservations.manage. The seller receives the entire stay price.

## Behavior changes

- D-PKG-02 applies the derived percentage when booking a tour. Two guests at RM300 with a 10% reduction pay RM540.
- D-PKG-03 uses the configured leg lengths. Moves keep the original nightly amounts. Move or cancel each linked reservation separately. Only name and nationality are copied to a partner guest.
- D-PKG-04 reverses posted package transport charges with room and inclusion charges. Cancellation fees follow existing policy. The posting tests replay room, tour and transport charges and reversals on the open business date.

## Frontend contract

PUT the package setup route with legs in order. Each takes default_nights 1–30, leg_property_id for a lodge, partner_rate_plan_id for a partner, or third_party_name for an external hotel. Include the seller once. Total nights must match the plan. GET returns legs.

Under /p/{property:code}/packages, JSON routes require the Packages flag and reservations.manage unless stated otherwise.

- POST /quote (packages.quote) and POST / (packages.store) require rate_plan_id, guest_id, arrival YYYY-MM-DD and rooms (1–30). Each room takes room_type_id, adults 1–99, optional child_ages 0–17 and partner_rooms keyed by property ID. Optional activity_ids replaces the default selection. Quote returns total and amounts as decimal strings. Store returns reservation_id and reference with 201. Activities need facilities.book and Facilities enabled.
- PUT /{reservation}/dates (packages.dates) takes arrival. POST /{reservation}/cancel (packages.cancel) has no fields. Both return reservation_id. Use the lodge's own arrival.
- POST /tours (packages.tour) requires Facilities, facilities.book and either reservation_id with reservations.manage or event_id with events.manage. Send rate_plan_id, booking_date, starts_at and ends_at HH:mm, adults and optional child_ages. Returns facility_booking_id and amount with 201. Use existing facility post and cancel routes.
- Invalid input returns 422. Other properties return 404. Missing permissions return 403.

## Results

The initial rebase onto 99c5e1f had no conflicts. All 22 extras migration timestamps were distinct. All 17 affected modules passed after rebase.

Pint dirty passed. PHPStan reported no errors. Composer audit found no security advisories. Packages passed 18 tests with 77 assertions. FrontDesk 39, Reservations 44, Folio 38, Facilities 34, Transportation 64 and Rates 58 passed.

## Open

Audit pending. Date changes preserve length and refuse posted nights. No flexible itinerary editor, extra-night extension, manual override or guest document copying. The reversal action is tested separately for checked-in charges because normal cancellation only accepts confirmed stays. Event tours reuse event bookings but lack a dedicated end-to-end tour test.
