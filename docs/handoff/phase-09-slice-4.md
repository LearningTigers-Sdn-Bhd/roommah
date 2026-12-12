# Phase 09 slice 4: Change a booking

Starting SHA: `c0225ca`

## Built

- Built `NightPriceChangePreview` and `ChangeNightPrice` using the audited ledger lock order (`ReservationUnit` -> `OpenBusinessDate::lockForProperty()` -> `Folio`s in ascending ID order), atomic `ReverseLine` + `PostNightLines` replacement with fresh property-scoped idempotency keys (`night:{id}:fix:{n}`), preserved `service_date`, and posting on the open business date.
- Enforced `reservations.change-price`, mandatory `reason`, optional `expected_difference` stale-preview check, and terminal-state refusal on `CheckedOut`, `Cancelled`, and `NoShow` units.
- Built `UnitPartyChangePreview` and `ChangeUnitParty` with room occupancy bounds (`max_adults`, `max_children`), attached-guest floor check, and `expected_after` stale-preview guard.
- Built `RemoveUnit`, `DetachGuest`, `RemoveUnitAddOn`, `UpdateReservationRemarks`, and `UpdateReservationCompany` (syncs future routing rules while leaving posted folio lines untouched).
- Split edit controllers by resource: `ReservationUnitController`, `ReservationUnitPriceController`, `ReservationUnitGuestController`, `ReservationUnitAddOnController`, and `ReservationDetailsController`.
- Added `ChangeBookingTest` covering terminal-state refusals (`CheckedOut` and `Cancelled`) across every edit, posted night correction ledger math and replay safety, closed business date and closed folio rollback, occupancy limits, stale previews, permissions, remarks, and company routing.

## Ported from estatell

| estatell file                                                                                            | Roommah file                                          | Change                                                                                                                                                                                                                                                                                        |
| -------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Services/Reservations/NightPriceChangePreview.php`, `app/Actions/Reservations/ChangeNightPrice.php` | Same paths                                            | Refused `CheckedOut` units per Phase 09 rule; locked the unit before the business date via `OpenBusinessDate::lockForProperty()`; scoped all `folio_lines` lookups by `property_id`; added `expected_difference` stale-preview guard; enforced `reservations.change-price` inside the Action. |
| `app/Services/Reservations/UnitPartyChangePreview.php`, `app/Actions/Reservations/ChangeUnitParty.php`   | Same paths                                            | Added `expected_after` stale-preview check and `below_attached_guests` guard; omitted transport/package branches (Phase 23).                                                                                                                                                                  |
| `app/Actions/Reservations/{DetachGuest,RemoveUnitAddOn,UpdateReservationCompany}.php`                    | Same paths + `RemoveUnit`, `UpdateReservationRemarks` | Enforced terminal-state refusal on every edit; scoped every lookup by `property_id`.                                                                                                                                                                                                          |

## Left out

- Cancellation, no-show, reinstate, room moves, and date changes (Phase 11).
- Company credit limit checks and AR invoice guards (Phase 19).
- Package inclusions and boat/road transport fare resync (Phase 23).

## Fixed while porting

| ID or new | Problem                                                                                                        | Fix                                                                                                                    | Test                                               |
| --------- | -------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| New       | estatell allowed `ChangeNightPrice` on `CheckedOut` units and did not lock open `business_dates` before folios | Refused `CheckedOut`, `Cancelled`, and `NoShow` units; locked `ReservationUnit` before `OpenBusinessDate` and `Folio`s | `tests/Feature/Reservations/ChangeBookingTest.php` |
| New       | estatell `NightPriceChangePreview::nextFix()` queried `folio_lines` without `property_id`                      | Scoped `idempotency_key` queries by `property_id`                                                                      | `tests/Feature/Reservations/ChangeBookingTest.php` |

## Behavior changes

- Every edit — including nightly price changes — now refuses `CheckedOut` and `Cancelled` units (estatell allowed price changes on `CheckedOut` units).

## Frontend contract

| Method and URL                                                                       | Route name                           | Action                                      | Permission                  |
| ------------------------------------------------------------------------------------ | ------------------------------------ | ------------------------------------------- | --------------------------- |
| `POST /p/{property:code}/reservations/{reservation}/units`                           | `reservations.units.store`           | Add unit                                    | `reservations.manage`       |
| `DELETE /p/{property:code}/reservations/{reservation}/units/{unit}`                  | `reservations.units.destroy`         | Remove confirmed unposted unit              | `reservations.manage`       |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/party/preview`      | `reservations.units.party.preview`   | Preview guest count change (JSON)           | `reservations.manage`       |
| `PUT /p/{property:code}/reservations/{reservation}/units/{unit}/party`               | `reservations.units.party.update`    | Update guest count & child ages             | `reservations.manage`       |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/price/preview`      | `reservations.units.price.preview`   | Preview nightly price change (JSON)         | `reservations.change-price` |
| `PUT /p/{property:code}/reservations/{reservation}/units/{unit}/price`               | `reservations.units.price.update`    | Apply nightly price override/correction     | `reservations.change-price` |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/guests`             | `reservations.units.guests.attach`   | Attach guest to unit                        | `reservations.manage`       |
| `DELETE /p/{property:code}/reservations/{reservation}/units/{unit}/guests/{guestId}` | `reservations.units.guests.detach`   | Detach guest from unit                      | `reservations.manage`       |
| `POST /p/{property:code}/reservations/{reservation}/units/{unit}/add-ons`            | `reservations.units.add-ons.store`   | Schedule unit add-on                        | `reservations.manage`       |
| `DELETE /p/{property:code}/reservations/{reservation}/units/{unit}/add-ons/{addOn}`  | `reservations.units.add-ons.destroy` | Remove unposted add-on                      | `reservations.manage`       |
| `PUT /p/{property:code}/reservations/{reservation}/remarks`                          | `reservations.remarks.update`        | Update categorized remarks                  | `reservations.manage`       |
| `PUT /p/{property:code}/reservations/{reservation}/company`                          | `reservations.company.update`        | Link/unlink company and sync future routing | `reservations.manage`       |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    824 passed (5993 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice.

## Audit corrections

- Night corrections lock the unit before the open business date, matching room posting. While a business date is auditing, both preview and posting refuse a correction of charged nights.
- Group edits reject mixed valid and missing unit selections before any write. A booked unit with charges on a master folio cannot be removed.
