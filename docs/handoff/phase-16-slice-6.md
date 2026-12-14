# Phase 16 slice 6: Booking site settings

## Built

Per-property flag and mode, test payment default, publication, template selection/images, public rates, FAQs/topics/nearby places/transport, and owner API credentials and return addresses.

## Ported from estatell

Source pinned to `352deaf75`.

| estatell file                                        | Roommah file                                       | Change                                                                            |
| ---------------------------------------------------- | -------------------------------------------------- | --------------------------------------------------------------------------------- |
| `database/seeders/SiteTemplateSeeder.php`            | `database/seeders/SiteTemplateSeeder.php`          | Seed two draft templates and slots without overwriting registry entries.          |
| `app/Actions/BookingEngine/IssueBookingApiToken.php` | `app/Actions/BookingEngine/RotateBookingToken.php` | Keep client identity; return plaintext once; expire issued tokens after one year. |

## Left out

Microsite rendering, partner/view-as UI, Maps lookup integration, and provider demo environment.

## Fixed while porting

BookingSiteSettingsTest checks settings permissions, foreign property/template/photo boundaries, atomic content refusal, offline mode, rate guard, token rotation and revocation, return allowlist and content publication.

## Behavior changes

New sites default to test payments. API-only sites can be taken offline without deleting client history.

## Frontend contract

Staff prefix `/p/{property:code}/settings/booking-website`, route names `settings.booking-website.*`. General props: `site`, `slug`, `templates`, `rate_plans`; content: `faqs`, `topics`, `nearby_places`, `approved_places`, `transport`; API: `client`, `return_addresses`. Save via PUT on general/content, `publication` (`published`), `payment-mode` (`payment_mode`), `rates/{ratePlan}` (`bookable`), and `api/return-addresses` (0–10 HTTPS URLs). POST `design/images/{slot}` takes raster `image` or `media_id`. POST/DELETE `api/token` issue/revoke; issuance returns JSON once. Dedicated `.manage`, `.publish`, `.payment-mode`, `.api` permissions. Admin PUT `/admin/properties/{property}/booking-engine-mode` takes `enabled` and/or `mode`, requires admin 2FA.

## Results

The recovered payments, auth, reads, checkout, cancellation and schema depended on each other, so the runnable backend lands together. Handoffs remain separate. Verification: focused booking and architecture suite passed 56 tests / 508 assertions on isolated PostgreSQL; additional final results are recorded in the delivery summary.

## Open

Property API sites must be published. Booked guests keep token-based management when a site goes offline. Template registry entries start as draft and need deployment approval before use.
