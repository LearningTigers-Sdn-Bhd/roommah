# Phase 20 slice 5: Group mode

## Built

- Staff with active memberships at two or more live properties in one group can open that group's dashboard, forecast, reports and reservations.
- Dashboard tiles and alerts use the property's business date. Forecast and performance reuse the property's History & forecast rows. The monthly forecast includes closed periods from the prior year where available.
- Group reservations reuse property booking and balance queries. A property-specific role gates booked rows and guest identity search.
- Designated existing property reports run side by side with property-scoped permissions and totals.

## Ported from estatell

| estatell file                                                                        | Roommah file                                                                                | Change                                                                                                |
| ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| `Services/Group/GroupProperties.php`, `Http/Middleware/EnsureGroupAccess.php`        | `app/Services/Group/GroupAccess.php`, `app/Http/Middleware/EnsureGroupAccess.php`           | Resolve live memberships and each property's permissions before any group data is read.               |
| `Services/Group/GroupDashboard.php`, `GroupForecast.php`, `GroupPropertyReports.php` | `app/Services/Group/GroupDashboard.php`, `GroupPerformance.php`, `GroupPropertyReports.php` | Reuse Roommah's dashboard and report definitions.                                                     |
| `Services/Group/GroupReservationList.php`                                            | `app/Services/Group/GroupBookings.php`                                                      | Combine scoped property queries and redact booker identity and search where `guests.view` is missing. |

## Left out

Group timeline, consolidated PDF and CSV exports, the booking peek panel, last-group persistence and additional property-report variants. The group links open existing property routes for detail and editing.

## Fixed while porting

| ID or new    | Problem                                                                                                                    | Fix                                                                                                             | Test            |
| ------------ | -------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | --------------- |
| Group scope  | Group membership could expose properties where a user has no active access, or money or booking details beyond their role. | Require two live memberships, scope before querying and check permissions per property.                         | `GroupModeTest` |
| Guest search | Booking search could infer identity at a property without guest permission.                                                | Disable identity search and omit booker fields in that property's query. Match guest IDs to the property's ID.  | `GroupModeTest` |
| Currencies   | A combined row could add amounts denominated in different currencies.                                                      | Calculate each currency's totals from its own report rows only, using the existing report's decimal arithmetic. | `GroupModeTest` |

## Behavior changes

Mixed-currency groups return a separate total for each currency. Group mode excludes support sessions because a support session covers one property. Group bookings are read-only and show the existing posted balance for each reservation in its own currency.

## Frontend contract

| Method and URL                                     | Route name               | Page component           | Props                                                                                                                    | Permission                                                                                          |
| -------------------------------------------------- | ------------------------ | ------------------------ | ------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------- |
| GET `/groups`                                      | `group.index`            | `group/index`            | `groups` with ID, name and accessible live property count.                                                               | Verified staff                                                                                      |
| GET `/g/{propertyGroup}/dashboard`                 | `group.dashboard`        | `group/dashboard`        | `group`, `properties`, deferred `dashboard: GroupDashboardRow[]`                                                         | Two active live memberships in this group. Tiles follow local role.                                 |
| GET `/g/{propertyGroup}/forecast`                  | `group.forecast`         | `group/forecast`         | `group`, `properties`, `filters`, deferred `forecast: GroupPerformanceData`                                              | Group access. Only `reports.view` properties contribute.                                            |
| GET `/g/{propertyGroup}/reports`                   | `group.reports`          | `group/reports`          | Same base props with deferred `report: GroupPerformanceData`                                                             | Group access. Only `reports.view` properties contribute.                                            |
| GET `/g/{propertyGroup}/property-reports/{report}` | `group.property-reports` | `group/property-reports` | Group, report key, allowlisted reports, filters, page and deferred result with separate property rows, dates and totals. | Group access. `reports.view` at each property and `guests.view` for Front desk reports.             |
| GET `/g/{propertyGroup}/reservations`              | `group.reservations`     | `group/reservations`     | Group, visible properties, excluded property codes, filters and paginated `GroupBookingData`.                            | Group access. `reservations.view` per property, `guests.view` for booker names and identity search. |

There are no group writes. Forecast accepts `start_month` in `YYYY-MM` and `months` from 1 to 24. Reports accept paired `from` and `to` dates of up to 366 days. Property reports narrow the range to what each report supports and return its effective dates. Bookings accept paired dates, property code, search, a reservation status, and `all`, `arrivals`, `departures` or `in_house` as `rule`. Relative booking dates use each property's own business date.

## Results

Pint and PHPStan passed. Architecture tests passed with 9 tests. Focused group tests passed with 3 tests and 133 assertions on the isolated database. Composer audit reported no security vulnerability advisories.

## Open

Owner frontend wiring and phase audit.
