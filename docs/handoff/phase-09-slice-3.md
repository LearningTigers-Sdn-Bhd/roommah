# Phase 09 slice 3: Reservation page

Starting SHA: `0dedf51`

## Built

- Built `ReservationOverview`, `ReservationGuestRows`, and `ReservationActivityFeed` to batch-load units, nights, add-ons, day-use blocks, occupants, remarks, sales person, and activity log entries in fixed query counts.
- Added typed `spatie/laravel-data` DTOs (`ReservationPageData`, `ReservationUnitDetailData`, `ReservationUnitNightData`, `ReservationUnitAddOnData`, `ReservationGuestRowData`, `ReservationActivityData`) preserving decimal money strings.
- Built `ReservationPageController::show` behind `can:reservations.view` and `Route::scopeBindings()`, redacting guest PII when the user lacks `guests.view`.
- Registered `[0-9]{1,18}` route patterns for reservation route parameters in `AppServiceProvider::configureRoutePatterns()` so malformed or oversized IDs always answer 404.
- Updated `BookingFormController::store` to redirect via the named `reservations.show` route.
- Added `ReservationPageTest` covering multi-unit mixed-status stays, permissions, PII redaction, property isolation, malformed/oversized IDs, and fixed query counts as units and guests grow.

## Ported from estatell

| estatell file                                                          | Roommah file                                                      | Change                                                                                                                     |
| ---------------------------------------------------------------------- | ----------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `app/Services/Reservations/ReservationOverview.php`                    | `app/Services/Reservations/ReservationOverview.php`               | Batch-loaded units, nights, add-ons, day-use, and posted idempotency keys in fixed queries; reused `ReservationMoney`.     |
| `app/Services/Reservations/ReservationGuestRows.php`                   | `app/Services/Reservations/ReservationGuestRows.php`              | Removed `app()` call; redacted guest `full_name`, `email`, `phone`, and `nationality_code` when `$canViewGuests` is false. |
| `app/Http/Controllers/Reservations/ReservationController.php` (`show`) | `app/Http/Controllers/Reservations/ReservationPageController.php` | Split reservation page out of 694-line `ReservationController`.                                                            |

## Left out

- Registration card links, door PINs/cards, and folio tab actions (Phases 10, 11, 18).
- Package inclusions and boat/road transport legs (Phase 23).

## Fixed while porting

| ID or new | Problem                                                                                                    | Fix                                                                                             | Test                                                 |
| --------- | ---------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- | ---------------------------------------------------- |
| New       | estatell `ReservationGuestRows` exposed `$unitGuest->guest->full_name` even when `$canViewGuest` was false | Redacted guest name, phone, email, nationality, and ID when user lacks `guests.view`            | `tests/Feature/Reservations/ReservationPageTest.php` |
| New       | Oversized numeric route IDs (`99999999999999999999`) overflowed PostgreSQL `bigint` with 500               | Added reservation route parameter names to `[0-9]{1,18}` route patterns in `AppServiceProvider` | `tests/Feature/Reservations/ReservationPageTest.php` |

## Behavior changes

- Staff with `reservations.view` but without `guests.view` receive `null` for booker and occupant PII fields on the reservation page.

## Frontend contract

| Method and URL                                      | Route name          | Page component      | Props (Data class)    | Permission          |
| --------------------------------------------------- | ------------------- | ------------------- | --------------------- | ------------------- |
| `GET /p/{property:code}/reservations/{reservation}` | `reservations.show` | `reservations/show` | `ReservationPageData` | `reservations.view` |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    820 passed (5922 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice.
