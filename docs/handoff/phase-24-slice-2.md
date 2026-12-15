# Phase 24 slice 2: Load and data

## Built

ReleaseLoadSeeder requires testing and a test database. It creates 100 rooms and ten one-night stays per day across two calendar years. The daily test log records duration and a hash for queries taking at least 100 ms. SQL and bindings stay out of that log.

## Ported from estatell

None.

## Left out

No production seeding. Existing query-count tests cover StayViewTest, ReservationListTest, FolioStatementAndOperationsTest, RateCalendarTest, ReportFrameworkTest, AuditReadinessTest and ArPaymentTest.

## Fixed while porting

NightInclusions groups eager-loaded rules by rate plan for one property and one batch. NightChargeQuote holds no mutable cache. Forecasts, scheduled rows, price previews, online offers and the room posting step reuse their own snapshots. Temporary online nights carry the plan ID. PackageBookingTest verifies one inclusion query across two nights.

## Behavior changes

No intended change to monetary results. Two partial indexes cover pending arrivals and in-house departures.

## Frontend contract

No route, prop or validation changes.

## Results

- Pint passed. PHPStan reported zero errors. Composer audit found no security vulnerability advisories.
- Full parallel suite passed. 2,015 tests and 21,243 assertions.
- LoadTest synchronized two staff transactions through AuditRace. One won, one received not_available. The property had exactly two reservations including the pre-existing stay.
- Local PostgreSQL fixture contained 100 rooms, 7,300 reservations, 7,300 folios, 7,300 payments and 730 audits. The ledger summed to 0.00. The test checks each folio separately.
- EXPLAIN ANALYZE selected reservation_units_due_arrivals and reservation_units_due_departures against the closed history.

## Open

The sample uses one synthetic guest and closed historical stays. The index probes had no due stays. These are local regression checks, not production latency measurements. Staging concurrency remains pending.
