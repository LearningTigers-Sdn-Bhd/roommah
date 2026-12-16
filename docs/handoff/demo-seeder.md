# Demo hotels and booking source defaults

## Built

- `DemoSeeder` creates three live hotels: Demo City Hotel, Demo Beach Resort and Demo Hillside Homestay. One platform admin owns all three. The sign-in comes from `DEMO_ADMIN_EMAIL` and `DEMO_ADMIN_PASSWORD`.
- Each hotel has rooms, prices for a year and seven closed business dates. Stays are checked out, in house, due in, due out, future, cancelled and no-show. Payments and night audits are real.
- The seeder uses the app's own Actions on a moved clock, so the ledger follows the normal rules. It runs queued work in place and sends no email.
- A second run skips existing hotels and updates the admin password. The seeder refuses to run in production.

## Fixed

| Problem                                                                                                                                          | Fix                                                                                                                         | Test                         |
| ------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------- | ---------------------------- |
| A new hotel had no booking sources and no page to add them, so staff could not make a booking. The port left out estatell's `SeedBookingSources` | `SeedBookingSources` runs when a property is created. `php artisan catalogues:seed` adds the sources to existing properties | `SeedBookingSourcesTest.php` |

## Behavior changes

New properties start with Phone, WhatsApp, Email, Company / Travel agent and Walk-in. The Booking Engine source is still created when the booking site is published.

## Left out

- Staff logins for other roles, a company account, and data for meals, transport, facilities, packages and unit owners. Those modules start switched off.

## Results

- Pint and PHPStan passed with no errors.
- Passed: DemoSeeder, Reservations, Catalogues, BookingEngine, SelfCheckIn, Property, Staff, Rates, Registration, Onboarding, Channels, Packages and Arch tests.
- Seeded an empty local database in under 15 seconds. Requested every staff page that needs only a property, for all three hotels, with no server error. Modules that are switched off answered 404.

## Open

- The pages were requested without a browser, so their layout was not checked.
- If the seeder stops halfway, the unfinished hotel is skipped on the next run. Start again from an empty database.
