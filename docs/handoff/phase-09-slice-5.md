# Phase 09 slice 5: Group and bed bookings

Starting SHA: `19a0995`

## Built

- Added `AddDayUseUnit` using `ClaimInventory::dayUse()` and `Room::lockForUpdate()` to enforce overnight and day-use overlap checks under lock while preserving valid adjacent time slots (`unit_day_uses_no_overlap` GiST exclusion).
- Wired `AddUnit` to delegate `StayType::DayUse` lines to `AddDayUseUnit`, and updated `CreateReservation` to support whole-dorm buyouts (`whole_room_id`, locking the dorm room, consuming all active beds, and splitting override totals via `Money::split`).
- Built `UpdateReservationGroup` (group naming, `MasterPays`/`MasterPaysAll`/`EachPays` billing mode routing sync, and refusal when the Master folio holds net payments).
- Built all-or-nothing group edit actions (`AddGroupAddOn`, `ChangeGroupNightPrice`) using `DB::transaction()` and `ActionRefused` rollback (no hand-written `beginTransaction`/`rollBack`), locking units in ascending ID order.
- Added `ReservationGroupController` and routes for group settings, group add-ons, and group night price updates.
- Added `GroupBedAndDayUseTest` covering mixed groups, `MasterPays`/`MasterPaysAll`/`EachPays` routing before and after edits, whole-dorm vs individual bed conflicts, day-use adjacent slots vs overlaps vs overnight conflicts, and all-or-nothing group rollbacks.

## Ported from estatell

| estatell file                                                                               | Roommah file                                     | Change                                                                                                                                                                              |
| ------------------------------------------------------------------------------------------- | ------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Actions/Reservations/AddDayUseUnit.php`                                                | `app/Actions/Reservations/AddDayUseUnit.php`     | Wrapped in `ClaimInventory::dayUse()` + `Room::lockForUpdate()`; enforced `reservations.change-price` + `override_reason` on day-use plan overrides; omitted declined auto add-ons. |
| `app/Actions/Reservations/CreateReservation.php` (`addWholeRoom`)                           | `app/Actions/Reservations/CreateReservation.php` | Added `Room::lockForUpdate()` on whole-dorm buyouts; matched `WholeRoom::$roomId`.                                                                                                  |
| `app/Actions/Reservations/{UpdateReservationGroup,AddGroupAddOn,ChangeGroupNightPrice}.php` | Same paths                                       | Replaced manual `DB::beginTransaction()`/`rollBack()` with `DB::transaction()` + `ActionRefused`; locked `OpenBusinessDate` before units in `ChangeGroupNightPrice`.                |

## Left out

- Group date changes and group check-out (Phase 11).

## Fixed while porting

| ID or new | Problem                                                                                                | Fix                                                                        | Test                                                   |
| --------- | ------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------- | ------------------------------------------------------ |
| New       | estatell `AddGroupAddOn` and `ChangeGroupNightPrice` used manual `DB::beginTransaction()`/`rollBack()` | Replaced with `DB::transaction()` + `ActionRefused` and audited lock order | `tests/Feature/Reservations/GroupBedAndDayUseTest.php` |

## Behavior changes

- None.

## Frontend contract

| Method and URL                                                     | Route name                         | Action                                                   | Permission                  |
| ------------------------------------------------------------------ | ---------------------------------- | -------------------------------------------------------- | --------------------------- |
| `PUT /p/{property:code}/reservations/{reservation}/group`          | `reservations.group.update`        | Update group name, billing mode, collected-tax payer     | `reservations.manage`       |
| `POST /p/{property:code}/reservations/{reservation}/group/add-ons` | `reservations.group.add-ons.store` | Add one add-on to selected units (all-or-nothing)        | `reservations.manage`       |
| `PUT /p/{property:code}/reservations/{reservation}/group/price`    | `reservations.group.price.update`  | Set nightly price across selected units (all-or-nothing) | `reservations.change-price` |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    828 passed (6024 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice.

## Audit corrections

- Day-use prices entered without a day-use plan require the same price permission and reason as overrides of an existing day-use quote.
