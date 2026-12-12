# Phase 08 slice 2: Availability engine

## Built

- Built `AvailabilityService` (`nights`, `nightsForRoomTypes`, `availableForStay`, `unitsByRoom`, `blockedUnits`) for overnight room and bed availability using `CarbonImmutable` arrival-inclusive, departure-exclusive date ranges (no `spatie/period`).
- Built `OccupancySources` as the single aggregation seam for inventory demand, backed by `OccupancySource` (`ReservationOccupancySource`) and `HoldSource` (`NullHoldSource`, ready for Phase 16 booking-engine holds).
- Built `DayUseAvailability` (`freeRooms`, `isFree`, `hasLiveBlockBetween`) and `FreeUnits` (`forStay`, `wholeRooms`, `isSellable`, `firstTakenNight`) covering room/bed blocks, unassigned demand, whole-dorm buyouts, overnight/day-use boundary overlaps, and early vacates.
- Built `ClaimInventory` (`__invoke` and `dayUse`) to lock `room_types` with `lockForUpdate()`, recheck live availability inside the transaction, and refuse claims when insufficient units remain free.
- Added feature tests in `tests/Feature/Availability/AvailabilityTest.php` and a real two-connection PostgreSQL race test in `tests/Feature/Availability/ClaimInventoryConcurrencyTest.php`.

## Ported from estatell

| estatell file                                       | Roommah file                                               | Change                                                                                                                                                                                                                                                                                                    |
| --------------------------------------------------- | ---------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Services/Availability/AvailabilityService.php` | `app/Services/Availability/AvailabilityService.php`        | Replaced `spatie/period` with `CarbonImmutable` date math; moved occupancy queries behind `OccupancySources` / `OccupancySource` / `HoldSource` contracts so `Availability` (L4) never depends upward on `Reservations` (L6) or `BookingEngine` (L8); guarded cross-property `nightsForRoomTypes` inputs. |
| `app/Services/Availability/NightAvailability.php`   | `app/Services/Availability/NightAvailability.php`          | Made `final readonly`.                                                                                                                                                                                                                                                                                    |
| `app/Services/Availability/DayUseAvailability.php`  | `app/Services/Availability/DayUseAvailability.php`         | Uses `OccupancySources` contract and `FreeUnit` value object; rejects invalid `endsAt <= startsAt` windows.                                                                                                                                                                                               |
| `app/Services/Availability/FreeUnits.php`           | `app/Services/Availability/FreeUnits.php`                  | Uses `CarbonImmutable` and `OccupancySources`; omitted walk-in `notReadyReasons` and timeline `freeFrom` until FrontDesk phase needs them.                                                                                                                                                                |
| —                                                   | `app/Actions/Availability/ClaimInventory.php`              | New transactional lock-and-recheck action for claiming the last room, bed, or day-use slot.                                                                                                                                                                                                               |
| —                                                   | `app/Services/Reservations/ReservationOccupancySource.php` | Implements `OccupancySource` on the `Reservations` (L6) side; marks all beds taken when a whole dorm room is assigned.                                                                                                                                                                                    |

## Left out

- Live checkout holds (`HeldUnits` — Phase 16 binds `HoldSource`).
- Walk-in `notReadyReasons` and timeline `freeFrom` helpers on `FreeUnits` (deferred to FrontDesk / Reservations UI phases).
- `spatie/period` (excluded by `docs/packages.md`).

## Fixed while porting

| ID or new | Problem                                                                                                                          | Fix                                                                                                                                         | Test                                                                                    |
| --------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| New       | estatell `AvailabilityService` imported `UnitNight`, `UnitStatus`, and `HeldUnits` directly, creating upward module dependencies | Introduced `OccupancySource`, `HoldSource`, and `OccupancySources` in `Availability` (L4), implemented by `ReservationOccupancySource` (L6) | `tests/Arch/ModuleDirectionTest.php`, `tests/Feature/Availability/AvailabilityTest.php` |
| New       | `AvailabilityService::nightsForRoomTypes()` did not reject mixed-property room types                                             | Added same-property check throwing `InvalidArgumentException`                                                                               | `tests/Feature/Availability/AvailabilityTest.php`                                       |
| New       | `DayUseAvailability::freeRooms()` did not guard inverted time windows (`endsAt <= startsAt`)                                     | Returned empty list when `endsAt <= startsAt`                                                                                               | `tests/Feature/Availability/AvailabilityTest.php`                                       |

## Behavior changes

- None for availability results. `ClaimInventory` provides a dedicated transactional lock-and-recheck entrypoint for writers.

## Frontend contract

None (backend service/action slice; no routes or Inertia pages).

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    790 passed (5625 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- Phase 16 will bind its booking-engine hold implementation to `App\Services\Availability\Contracts\HoldSource`.
