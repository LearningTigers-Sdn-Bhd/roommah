# Phase 08 slice 1: Stay and ledger schema

Starting SHA: `6bf3a82f13cb150aa159788e8097f66f841c3416`

## Built

- Created 15 clean create migrations for `companies`, `booking_sources`, `market_segments`, `reservations`, `reservation_units`, `reservation_unit_children`, `unit_nights`, `unit_guests`, `unit_add_ons`, `unit_day_uses`, `reservation_unit_tax_waivers`, `folios`, `folio_lines`, `folio_routing_rules`, and `payments`.
- Enforced cross-property integrity at the PostgreSQL layer via composite unique keys `(id, property_id)` and composite foreign keys across property-scoped tables, plus `BEFORE INSERT OR UPDATE` scope-guard triggers on child tables without `property_id` (`unit_nights`, `unit_guests`, `unit_add_ons`, `unit_day_uses`, `folio_routing_rules`).
- Added partial unique indexes `unit_nights_room_date_unique` and `unit_nights_bed_date_unique`, a trigger guard preventing a room and any of its beds from colliding on the same date, and the `unit_day_uses_no_overlap` GiST exclusion constraint (`btree_gist`).
- Added `property_id`, `posting_group` (UUID), property-scoped unique `(property_id, idempotency_key)`, covering balance index `folio_lines_folio_id_amount_index` (`INCLUDE (amount)`), and append-only triggers on `folio_lines` and `payments`.
- Added 15 models (`final`, strict types, `#[Fillable]`), 17 string-backed enums with `#[TypeScript]` and status transition rules, 15 property-scoped factories, morph map registrations in `AppServiceProvider`, and direct-DB constraint tests in `tests/Feature/Reservations/StayLedgerSchemaTest.php`.

## Ported from estatell

| estatell file                                                                                                                                                                                                                                                                                 | Roommah file                                                          | Change                                                                                                                                                                                                                                                                                                                                   |
| --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Migrations for `companies`, `booking_sources`, `market_segments`, `reservations`, `reservation_units`, `reservation_unit_children`, `unit_nights`, `unit_guests`, `unit_add_ons`, `unit_day_uses`, `reservation_unit_tax_waivers`, `folios`, `folio_lines`, `folio_routing_rules`, `payments` | `database/migrations/2026_12_12_080001_create_*` .. `080015_create_*` | Consolidated into one clean create migration per table with final columns, CHECK constraints, partial unique indexes, GiST exclusion, composite cross-property FKs, and scope-guard triggers. Added `property_id` and `posting_group` UUID to `folio_lines` with `(property_id, idempotency_key)` uniqueness and covering balance index. |
| `app/Models/{Company,BookingSource,MarketSegment,Reservation,ReservationUnit,ReservationUnitChild,UnitNight,UnitGuest,UnitAddOn,UnitDayUse,ReservationUnitTaxWaiver,Folio,FolioLine,FolioRoutingRule,Payment}.php`                                                                            | `app/Models/{Companies,Reservations,Folio,Payments}/*.php`            | Grouped by module, `final`, strict types, omitted relations to cut-list or later-phase tables (`PosOrderFolioLink`, `EInvoiceSubmission`, `PackageStay`, `Event`, `OtaChannel`, etc.).                                                                                                                                                   |
| `app/Enums/{CompanyType,CompanyStatus,CompanyMarket,BookingSourceType,BookingSourceIcon,SwatchColor,ReservationStatus,UnitStatus,BillingMode,StayType,CollectedTaxesPayer,TaxWaiverReason,FolioType,FolioStatus,RoutingRuleSource,PaymentPurpose,PaymentStatus}.php`                          | `app/Enums/{Companies,Reservations,Folio,Payments}/*.php`             | Grouped by module, added `#[TypeScript]`, omitted `Event` from `FolioType` and `Tone` helpers; added `PaymentStatus::canTransitionTo()`.                                                                                                                                                                                                 |

## Left out

- Company management actions, services, controllers, and routes (`companies` gets only its table, model, enums, and factory; Phase 19 adds its features).
- `ota_channels` FK on `booking_sources.ota_channel_id` (deferred to Channels phase; column and `booking_sources_ota_channel_check` preserved).
- `folio_manual_batches`, `migrated` flag on `folio_lines`, `event_id` on `folios`, `no_post` / `welcome_sent_at` on `reservation_units`, and agent payment schedule columns on `companies`/`reservations` (deferred to their respective phases).
- Cut-list POS, Bukku, QNE, Loyverse, and Wastays columns/relations.

## Fixed while porting

| ID or new | Problem                                                                                                                                             | Fix                                                                                                       | Test                                                                         |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| New       | estatell lacked DB-level cross-property FK enforcement on reservation, unit, folio, and payment links                                               | Added composite `(id, property_id)` / `(id, reservation_id)` FKs and scope-guard triggers on child tables | `tests/Feature/Reservations/StayLedgerSchemaTest.php`                        |
| New       | `folio_lines.idempotency_key` was globally unique and lacked `property_id` and `posting_group`                                                      | Added `property_id`, `posting_group` UUID, and `UNIQUE (property_id, idempotency_key)`                    | `tests/Feature/Reservations/StayLedgerSchemaTest.php`                        |
| New       | `unit_nights` partial unique indexes alone did not stop assigning both a room and one of its beds on the same date                                  | Added room-vs-bed collision check inside `unit_nights_guard_scope` trigger                                | `tests/Feature/Reservations/StayLedgerSchemaTest.php`                        |
| New       | `folio_routing_rules_category_check` in estatell omitted newer `TransactionCategory` cases (`transport`, `opening_balance`, `old_system`, `online`) | Matched CHECK constraint to all 21 `TransactionCategory` enum cases                                       | `database/migrations/2026_12_12_080014_create_folio_routing_rules_table.php` |

## Behavior changes

- `folio_lines` now requires `property_id` and `posting_group` (UUID), and `idempotency_key` is unique per property rather than globally.
- `folios` enforces at most one active (non-voided) Unit folio per `reservation_unit_id` via `folios_active_unit_unique`.

## Frontend contract

None (schema-only slice; no routes or Inertia pages).

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    783 passed (5590 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice.
