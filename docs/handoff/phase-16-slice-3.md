# Phase 16 slice 3: Search and content

## Built

Property list and content, room types, calendar, offers and basket pricing. Filter by feature, property reach, site mode, public rates and inventory.

## Ported from estatell

Source pinned to `352deaf75`.

| estatell file                                    | Roommah file                                     | Change                                              |
| ------------------------------------------------ | ------------------------------------------------ | --------------------------------------------------- |
| `app/Services/BookingEngine/BookingOffers.php`   | `app/Services/BookingEngine/BookingOffers.php`   | Use Roommah rate quote, occupancy and tax services. |
| `app/Services/BookingEngine/BookingCalendar.php` | `app/Services/BookingEngine/BookingCalendar.php` | Reuse property-local date for the entire range.     |

## Left out

Marketplace token provisioning, packages and microsite frontend.

## Fixed while porting

BookingSearchTest checks live rate, occupancy, stale quote, dates and bounded calendar queries. BookingSiteSettingsTest checks public content filtering.

## Behavior changes

Stale checkout totals are refused. Calendar queries stay bounded as the date range grows.

## Frontend contract

Under `/api/booking/v1`: GET `/properties`, `/sites/{slug}`, `/properties/{code}`, `/properties/{code}/room-types`, `/properties/{code}/calendar`; POST `/properties/{code}/offers` and `/properties/{code}/pricing`. Stay inputs use ISO dates, adults and child ages; money fields are decimal strings. Calendar takes `from` and `to`, up to 62 dates.

## Results

The recovered payments, auth, reads, checkout, cancellation and schema depended on each other, so the runnable backend lands together. Handoffs remain separate. Verification: focused booking and architecture suite passed 56 tests / 508 assertions on isolated PostgreSQL; additional final results are recorded in the delivery summary.

## Open

The search route exists but no issued client ability enables marketplace search.
