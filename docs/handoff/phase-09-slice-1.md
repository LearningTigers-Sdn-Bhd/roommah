# Phase 09 slice 1: Booking form

Starting SHA: `b9dc34a8eb79efcace255c7a7249325db0c65e7a`

## Built

- Added `reservations.view`, `reservations.manage`, and `reservations.change-price` permissions to `PermissionEnum` and assigned defaults in `DefaultRoleEnum` (Owner, Manager, FrontDesk, Finance).
- Extended `ClaimInventory` with `claimMany()` to lock all touched `room_types` rows in ascending ID order and recheck aggregated per-date availability inside the write transaction.
- Built `BookingQuote` (server-side overnight and day-use line pricing, restriction checks, live availability, and add-on totals via `ChargeQuantityResolver` and `ChargeChildPrices`) and `DayUseOffers`.
- Built `CreateBooking`, `CreateReservation`, `AddUnit`, `UnitNightPricer`, `AddUnitAddOn`, `AttachGuest`, `AssignRoom`, `AssignBed`, `SyncReservationStatus`, and `SyncRoutingRules`.
- Enforced server-decided pricing, `reservations.change-price` + mandatory `override_reason` for price overrides, and separate `rates.override-restrictions` + mandatory `restriction_override_reason` checks inside `UnitNightPricer`.
- Split `StoreBookingRequest` into `BookingStayRules`, `BookingGuestRules`, `BookingLineRules`, and `BookingInputMapper`; split controllers into `BookingFormController` and `BookingQuoteController`.
- Added feature tests (`BookingFormTest`) and a two-connection PostgreSQL race test (`BookingConcurrencyTest`).

## Ported from estatell

| estatell file                                                                                                                                                                                | Roommah file                                                                                   | Change                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Services/Catalogues/{ChargeChildPrices,ChargeQuantityResolver,ChildPriceSplit}.php`                                                                                                     | Same paths                                                                                     | Accepted scalar stay window params so `Catalogues` (L3) never depends upward on `Reservations` (L6).                                                                                                                                                                                                                                                                                                                                                 |
| `app/Services/Rates/DayUseOffers.php`                                                                                                                                                        | `app/Services/Rates/DayUseOffers.php`, `app/Data/Rates/DayUseOfferData.php`                    | Moved offer DTO and refusal constants into `Rates` (L4) so L4 never depends on `Reservations` (L6).                                                                                                                                                                                                                                                                                                                                                  |
| `app/Actions/Reservations/{CreateBooking,CreateReservation,AddUnit,AttachGuest,AssignRoom,AssignBed,AddUnitAddOn,SyncReservationStatus}.php`                                                 | Same paths + `UnitNightPricer.php`, `SyncRoutingRules.php`                                     | Split `AddUnit` pricing/overrides into `UnitNightPricer`; moved `SyncRoutingRules` into `Reservations` (L6); added `ClaimInventory::claimMany()` ascending lock order; enforced `reservations.change-price` + mandatory `override_reason`; locked `room_types` before guest creation in `CreateBooking` to prevent deadlocks with `GenerateDocumentPrefix`; omitted cut-list/later-phase calls (packages, transport legs, credit control, webhooks). |
| `app/Services/Reservations/{BookingQuote,BookingErrorKeys,ReservationRefusals,ReservationShortCode,UnitCapacity,BookingSourceOptions,MarketSegments,SalesPeople,ReservationFormOptions}.php` | Same paths                                                                                     | Removed `app()` calls; trimmed to Phase 09 scope; strict types and `final`.                                                                                                                                                                                                                                                                                                                                                                          |
| `app/Http/Requests/Reservations/{StoreBookingRequest,QuoteBookingLineRequest,FreeUnitsRequest,DayUseOffersRequest}.php`                                                                      | Same paths + `BookingStayRules`, `BookingGuestRules`, `BookingLineRules`, `BookingInputMapper` | Split 563-line `StoreBookingRequest` into section rule classes and mapper.                                                                                                                                                                                                                                                                                                                                                                           |
| `app/Http/Controllers/Reservations/ReservationBookingController.php`                                                                                                                         | `BookingFormController`, `BookingQuoteController`                                              | Split form/create from JSON quote/free-units/day-use-offers endpoints; omitted walk-in/past/migrated/old stay flows.                                                                                                                                                                                                                                                                                                                                 |

## Left out

- Walk-in check-in/payment (`CheckInWalkIn`, `WalkInPayment`), past/migrated/old stays (Phase 11 / later phases).
- Package pricing/activities, boat/road transport legs (Phase 23), company credit checks (Phase 19), webhooks (Phase 21).
- Cut-list integrations (POS, Bukku, QNE, Loyverse, Wastays).

## Fixed while porting

| ID or new | Problem                                                                                                                                                                                | Fix                                                                                                                   | Test                                                    |
| --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| New       | `CreateBooking` created guests (`FOR KEY SHARE` on `properties`) before locking `room_types`, causing a PostgreSQL deadlock when `NextDocumentNumber` locked `properties` concurrently | Lock all touched `room_types` in ascending ID order at the start of `CreateBooking`'s transaction before guest writes | `tests/Feature/Reservations/BookingConcurrencyTest.php` |
| New       | estatell `AddUnit` did not enforce `reservations.change-price` or require `override_reason` on overnight price overrides                                                               | Enforced `reservations.change-price` permission and non-empty `override_reason` inside `UnitNightPricer`              | `tests/Feature/Reservations/BookingFormTest.php`        |
| New       | `AttachGuest` in estatell allowed attaching guests to `CheckedOut` units                                                                                                               | Restricted `AttachGuest` to `Confirmed` and `CheckedIn` units                                                         | `tests/Feature/Reservations/BookingFormTest.php`        |

## Behavior changes

- Overnight price overrides now require `reservations.change-price` and a non-empty `override_reason` inside the Action.
- `BookingFormController::store` redirects to `/p/{property:code}/reservations/{id}` (will switch to named route `reservations.show` in Slice 3).

## Frontend contract

| Method and URL                                       | Route name                    | Page component        | Props (Data class)                               | Permission            |
| ---------------------------------------------------- | ----------------------------- | --------------------- | ------------------------------------------------ | --------------------- |
| `GET /p/{property:code}/reservations/new`            | `reservations.new`            | `reservations/create` | `BookingFormData`                                | `reservations.manage` |
| `POST /p/{property:code}/reservations`               | `reservations.store`          | Redirect              | —                                                | `reservations.manage` |
| `POST /p/{property:code}/reservations/quote`         | `reservations.quote`          | JSON                  | `BookingQuoteData`                               | `reservations.manage` |
| `GET /p/{property:code}/reservations/free-units`     | `reservations.free-units`     | JSON                  | `{ units: FreeUnit[], wholeRooms: WholeRoom[] }` | `reservations.manage` |
| `GET /p/{property:code}/reservations/day-use-offers` | `reservations.day-use-offers` | JSON                  | `{ offers: DayUseOfferData[] }`                  | `reservations.manage` |

| Form route                             | Fields and rules                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            | On success                                                            | On refusal                                                               |
| -------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| `POST /p/{property:code}/reservations` | `booking_source_id`, `arrival_date`, `departure_date`, `stay_type`, `arrival_time`, `departure_time`, `group_name`, `company_id`, `sales_person_id`, `market_segment_id`, `billing_mode`, `collected_taxes_payer`, `external_reference`, `notes`, `guests[]` (profile + optional `guest_id`, `update_profile`, `stays_in`, identity), `lines[]` (`room_type_id`, `rate_plan_id`, `adults`, `child_ages[]`, `beds`, `discount_id`, `override_total`, `override_reason`, `restriction_override_reason`, `room_id`, `bed_ids[]`, `whole_room_id`, `add_ons[]`) | Redirect to `/p/{property:code}/reservations/{id}` with success toast | Redirect back with positional errors (`lines.N.*`, `guests.N.*`, `form`) |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    812 passed (5796 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice.

## Audit corrections

- Booking validation keeps guest tabs out of flashed session input because they can contain identity numbers. The form can retain the entered rows on the client.
