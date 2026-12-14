# Phase 23 slice 6: Facility bookings

## Built

- A reservation books a facility or activity on one of its live rooms and one of its open folios. The server prices the booking, checks fixed sessions, capacity and private use, and refuses a full slot.
- A booking can be changed, posted to the folio once, and cancelled. Cancelling a posted booking reverses its charge once.
- Changing a stay's dates moves its bookings by the same shift. Cancelling the stay cancels them. Either is all or nothing: one booking that cannot move refuses the whole change.
- Activity calendar, facility timeline and day sheet reads. Slot crew (guide, boatman, boat) assignment. A guide or boat with an upcoming slot cannot be archived.
- New permission `facilities.book`, granted to Owner, Manager and Front desk.

## Ported from estatell

| estatell                                                                       | Roommah                                                                                 | Change                                                                                    |
| ------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| `BookFacility`, `UpdateFacilityBooking`                                        | `SaveFacilityBooking`, `FacilityBookingTerms`                                           | One action for create and edit. No event owner yet (slice 7).                             |
| `PostFacilityBooking`, `CancelFacilityBooking`, `ReverseFacilityBookingCharge` | `PostFacilityBooking`, `CancelFacilityBooking`                                          | Posting and cancelling use main's folio actions. Line idempotency key is `facility:{id}`. |
| `FacilityAvailability`                                                         | `FacilityAvailability`                                                                  | Peak overlap count with a sweep over start and end points.                                |
| `ActivityRunSheet`, `FacilityTimeline`, `AssignFacilitySlotCrew`               | `ActivityCalendar`, `FacilityTimeline`, `FacilityTimelineDay`, `AssignFacilitySlotCrew` | Read only. Guest names, phone and notes need `guests.view`.                               |
| Booking tables                                                                 | migrations `060100`–`060300`                                                            | Same-property composite foreign keys and CHECK rules.                                     |

## Fixed while porting

| Problem                                             | Fix                                                                 | Test                       |
| --------------------------------------------------- | ------------------------------------------------------------------- | -------------------------- |
| Two people can take the last place                  | Reservation, facility and booking rows are locked before counting   | `FacilityBookingTest` race |
| A stay change could leave bookings on the old dates | `SyncStayFacilities` runs inside the stay change transaction        | stay date and cancel tests |
| Deleting a guide or boat with upcoming slots        | Refused with `guide_has_upcoming_slots` / `boat_has_upcoming_slots` | `ActivityCalendarTest`     |

## Behavior changes

None for core flows. With the Facilities flag off the new routes answer 404 and the stay sync does nothing.

## Frontend contract

All paths are under `/p/{property:code}`. All need the `facilities` flag, else 404.

| Method and path                                  | Route name                 | Permission                             | Notes                                                                                                                                                                           |
| ------------------------------------------------ | -------------------------- | -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET `/reservations/{reservation}/facilities`     | `reservations.facilities`  | `reservations.view`                    | Page `reservations/facilities`: `bookings`, `facilities`, `folios`, `today`.                                                                                                    |
| POST `/facility-bookings/quote`                  | `facility-bookings.quote`  | `facilities.book`                      | JSON `amount`, `total`, `refusal`, `message`.                                                                                                                                   |
| POST `/facility-bookings`                        | `facility-bookings.store`  | `facilities.book`                      | `reservation_id`, `facility_id`, `booking_date`, `starts_at`, `ends_at`, `quantity`, optional `children`, `private`, `unit_amount`, `reservation_unit_id`, `folio_id`, `notes`. |
| PUT `/facility-bookings/{facilityBooking}`       | `facility-bookings.update` | `facilities.book`                      | Same fields except reservation and facility. A posted booking changes only `children` and `notes`.                                                                              |
| POST `/facility-bookings/{facilityBooking}/post` | `facility-bookings.post`   | `facilities.book`, `folio.post-charge` | Idempotent.                                                                                                                                                                     |
| DELETE `/facility-bookings/{facilityBooking}`    | `facility-bookings.cancel` | `facilities.book`                      | Idempotent.                                                                                                                                                                     |
| GET `/activities`                                | `activities.index`         | `reservations.view`                    | Page `activities/index`: `date`, `view`, `from`, `to`, `activities`, `slots`, `guides`, `boats`, `canAssign`.                                                                   |
| PUT `/activities/{facility}/crew`                | `activities.assign`        | `facilities.book`                      | `date`, `starts_at`, `ends_at`, `facility_guide_id`, `facility_boatman_id`, `facility_boat_id`.                                                                                 |
| GET `/facilities/timeline`                       | `facilities.timeline`      | `reservations.view`                    | JSON `from`, `to`, `rows`, `cells`. Default 14 days, 30 at most.                                                                                                                |
| GET `/facilities/{facility}/day?date=`           | `facilities.day`           | `reservations.view`                    | JSON `facility`, `date`, `slots`.                                                                                                                                               |

## Results

- Facilities: 29 passed, 319 assertions. Transportation: 64 passed. Staff: 34 passed. Reservations: 44 passed. Stay changes and cancellation: 5 passed. Architecture: 9 passed.
- Pint dirty and PHPStan passed, zero errors. Composer audit found no advisories.

## Open

- Tour booking (a day package as one facility booking) is built with day packages in slice 9 (D-031). The columns `tour_rate_plan_id` and `facility_booking_children` exist.
- Event-owned bookings and event folio posting come in slice 7. Night audit does not yet post facility charges. A booking posts only through the Post route. estatell posts each business date's bookings in night audit; no slice in phase 23 covers this, so the owner must decide where it belongs.
