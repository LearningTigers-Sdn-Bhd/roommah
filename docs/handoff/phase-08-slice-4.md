# Phase 08 slice 4: Room charge and scheduled add-on posting

Phase starting SHA: `6bf3a82f13cb150aa159788e8097f66f841c3416`

## Built

- Built `NightChargeQuote`, `NightQuote`, `QuotedCharge`, and `PostNightLines` to calculate and post room nights with stay discounts, booking discounts, unit tax waivers, bed tax rates, inclusive/exclusive taxes, and collected-tax splitting onto unit folios.
- Ported `PostRoomCharges`, `PostMissedNights`, and `PostScheduledAddOns` from estatell `Actions/NightAudit` into Roommah `app/Actions/Folio/`, using the shared ledger engine (`OpenBusinessDate`, `FolioRouter`, `PostFolioCharge`, `CreateFolio`) and `StayLedgerRepository` contract.
- Preserved eligible stay states (`CheckedIn` for today or earlier nights, `CheckedOut` for earlier missed nights only), go-live date bounds (`FirstBusinessDate`), distinct `posting_date` (today's locked open business date) vs `service_date` (the night/add-on date), and property-scoped idempotency keys (`night:{unit_night_id}`, `addon:{unit_add_on_id}`).
- Refused missing pricing settings (`missing_pricing_config`) and missing system transaction codes (`missing_transaction_code`) with actionable messages.
- Added end-to-end, replay, rollback-on-failure, retry-after-failure, and concurrent two-connection tests in `tests/Feature/Folio/RoomChargePostingTest.php`.

## Ported from estatell

| estatell file                                                                   | Roommah file                                | Change                                                                                                                                                                                                                                                        |
| ------------------------------------------------------------------------------- | ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Services/Folio/NightChargeQuote.php`, `NightQuote.php`, `QuotedCharge.php` | Same paths                                  | `final readonly` value objects; omitted `InclusionAllocator` (packages arrive in Phase 23); integrated `ReservationUnitTaxWaiver` filtering and `Tax::$bed_rate` directly via `StayLedgerRepository`.                                                         |
| `app/Actions/Folio/PostNightLines.php`                                          | `app/Actions/Folio/PostNightLines.php`      | Assigns one shared `posting_group` UUID across all lines of a night; accepts `BillableUnit`/`BillableNight` contracts.                                                                                                                                        |
| `app/Actions/NightAudit/PostRoomCharges.php`                                    | `app/Actions/Folio/PostRoomCharges.php`     | Moved to `Actions/Folio`; locks open business date via `OpenBusinessDate::lockForProperty()`; scopes idempotency by `property_id`; catches concurrent `UniqueConstraintViolationException` to replay; returns actionable messages for missing settings/codes. |
| `app/Actions/NightAudit/PostMissedNights.php`                                   | `app/Actions/Folio/PostMissedNights.php`    | Moved to `Actions/Folio`; replaced manual `DB::beginTransaction()`/`rollBack()` with `DB::transaction()` + `ActionRefused` rollback; property-scoped missed-night lookup.                                                                                     |
| `app/Actions/NightAudit/PostScheduledAddOns.php`                                | `app/Actions/Folio/PostScheduledAddOns.php` | Moved to `Actions/Folio`; locks open business date inside each add-on transaction; property-scoped idempotency (`addon:{id}`); refuses missing settings/codes with actionable messages.                                                                       |

## Left out

- Package `InclusionAllocator` inside `NightChargeQuote` (Packages arrive in Phase 23 per `docs/porting-rules.md`).
- Night audit orchestration, readiness panel, and `RetryRoomCharge` UI controller (NightAudit phase).
- `FolioPostability` city-ledger settled distinction (`folio_settled_to_city_ledger` arrives with CityLedger in Phase 19).

## Fixed while porting

| ID or new | Problem                                                                                                                                    | Fix                                                                                                                                                   | Test                                            |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------- |
| New       | `PostMissedNights` used hand-written `DB::beginTransaction()` / `DB::rollBack()` and unscoped `FolioLine::whereIn('idempotency_key', ...)` | Replaced with `DB::transaction()` + `ActionRefused` rollback and `where('property_id', $propertyId)`                                                  | `tests/Feature/Folio/RoomChargePostingTest.php` |
| New       | `PostRoomCharges` and `PostScheduledAddOns` did not lock the open `business_dates` row or guard missing `property_settings`                | Used `OpenBusinessDate::lockForProperty()` and added explicit `missing_pricing_config` / `missing_transaction_code` refusals with actionable messages | `tests/Feature/Folio/RoomChargePostingTest.php` |

## Behavior changes

- Missing property currency settings or missing `RoomRevenue`/`Discount` system transaction codes now return `missing_pricing_config` or `missing_transaction_code` with an actionable message on `PostingResult::$message`.

## Frontend contract

None (backend room-charge posting slice; no routes or Inertia pages).

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    802 passed (5727 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- Packages/inclusions (`InclusionAllocator`) will plug into `NightChargeQuote` in Phase 23.
- City ledger `folio_settled_to_city_ledger` refusal code will plug into `PostCharge`, `PostRoomCharges`, and `PostScheduledAddOns` in Phase 19.

## Audit corrections

- A whole-room booking of a dorm consumes all its active beds in the overnight availability count. The availability regression checks the count against the individually free beds.
- Concurrent whole-room and bed assignments now lock the same room before checking for conflicts. A two-connection PostgreSQL test covers direct writes as well as the existing last-room claim.
- Room posting checks that the guest folio is open before writing split taxes. The test verifies both balances stay at zero after refusal and the same posting succeeds after reopening.
- Reversals lock the open business date before the affected folios, matching posting order. Manual posting verifies staff property access before returning a replay, and reversal checks access before writing. Both refusals have regression assertions.
- Manual charge keys accept letters, digits, dots, underscores, and hyphens, with an optional `manual:` prefix. Other prefixes and tax-child suffixes are reserved for posting internals. Out-of-range charge amounts return a refusal before inserting ledger rows.

The room assignment lock is installed by a forward migration. Staff routes added in later phases must enforce their own permissions.
