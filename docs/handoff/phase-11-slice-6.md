# Handoff: Phase 11, Slice 6 — Dashboard and End-to-End Acceptance Journeys

- **Starting SHA:** `7b7c08988863b6436aaf74e5cdcd75bb07d969be` (Slice 5 HEAD: `5bef906`)
- **Branch:** `main`
- **Commit:** pending

## What was built

Operational ("Today") and management ("Performance") Front Desk Dashboard backend, the shared reusable **Occupancy / ADR / RevPAR** calculator (designed for reuse by Phase 14 Reports), and the complete **End-to-End Acceptance Journeys A–F** + `09-folio-test-cases.md` mapping. Also fixed the PostgreSQL concurrency cleanup in `GroupCheckOutTest` (which had silently left a `RoomType` row due to append-only triggers on `folio_invoice_issues` and `payments`).

### Relevant estatell source files

- `docs/18-front-desk/04-dashboard.md`, `docs/18-front-desk/06-dashboard-performance.md`
- `app/Services/Dashboard/{DashboardTiles,DashboardTodo,DashboardAlert,TodayBookings,PerformancePeriod,PerformanceSummary,ShareRounder}.php`
- `app/Http/Controllers/DashboardController.php`

### Roommah implementation paths

- **Permission:** added `PermissionEnum::ReportsView = 'reports.view'` (assigned to `Owner` and `Manager` in `DefaultRoleEnum`).
- **Enums (`app/Enums/FrontDesk/`):** `DashboardTab` (`performance`, `today`), `PerformancePreset` (`7d`, `30d`, `month`, `last-month`, `12m`).
- **Operational Dashboard (`app/Services/FrontDesk/Dashboard/`):**
    - `DashboardAlert` (property-local timezone business-date check: `current`, `pending`, `overdue`, `missing`).
    - `TodayBookings` (property-local timezone boundaries for reservations/units booked today).
    - `DashboardTiles` (arrivals, departures, in-house, 7-night tonight availability via `AvailabilityService::nightsForRoomTypes()`, room readiness where whole-room blocks override dirty status, today's bookings, and `reports.view`-gated month posted revenue vs booked nights).
    - `DashboardTodo` (prioritized overdue -> arrivals -> departures, grouping multi-unit reservations into one row, permission-aware actions).
- **Performance & Shared KPI Layer (`app/Services/FrontDesk/Performance/`):**
    - `DailyStatRow` (`final readonly` value object separating `soldUnits` from `paidSoldUnits`).
    - `AuditedDailyStatsProvider` contract + `NullAuditedDailyStatsProvider` default bound in `FrontDeskServiceProvider` (Phase 13 Night Audit extension point; never fabricates historical audited stats as 0).
    - `OccupancyAdrRevparCalculator` (**shared service reusable by Phase 14 Reports** — aggregates strictly from underlying totals, never averages daily percentages, returns `null` when denominators/sources are missing, handles complimentary stays via `paidSoldUnits`).
    - `PerformancePeriod` (business-date presets, 31 Oct -> 30 Sep clamping, 12m -> same range 1 year earlier, pickable months).
    - `ShareRounder` (largest-remainder rounding with deterministic tie-breaking summing to 100%).
    - `LeadTimeMetrics` (live arrivals in range, excludes walk-ins and cancelled/no-show, property timezone `created_at`, clamps negatives to 0, 4 buckets summing to 100%).
    - `ChannelMixMetrics` (grouped `unit_nights` by source, type, and company, shares summing to 100%).
    - `PerformanceSummary` (fixed query count independent of period length: 7 days == 12 months).
- **HTTP & Route:**
    - `App\Http\Controllers\FrontDesk\DashboardController` (`show`)
    - `GET /p/{property:code}/dashboard` (`front-desk.dashboard`, `can:front-desk.view`, in `routes/staff/stay-view.php`).

## Source behavior preserved & intentional changes

- Preserved all operational counting rules, property timezone boundaries, pending vs overdue night-audit alerts, aggregate-from-totals Occupancy/ADR/RevPAR math, complimentary stay exclusion from ADR denominator, lead-time exclusions/clamping, and 100% largest-remainder share rounding.
- Decomposed estatell's oversized `PerformanceSummary` (471 lines) into focused classes under `App\Services\FrontDesk\Performance\` (Level 7 `FrontDesk` module, cleanly consumable by Phase 14 Level 9 `Reports`).
- Left existing `GET /p/{property:code}` (`property.dashboard`) intact so Phase 01 property-status tests continue passing.

## End-to-End Acceptance Journeys & `09-folio-test-cases.md` mapping

`tests/Feature/FrontDesk/FrontDeskJourneysTest.php` covers all 6 end-to-end journeys and maps the Phase 10 deferred folio test cases:

| Journey | Scenario                                                                                                       | `09-folio-test-cases.md` IDs |
| ------- | -------------------------------------------------------------------------------------------------------------- | ---------------------------- |
| A       | Normal stay: auto-assign -> check-in -> post charges -> collect -> check-out -> close folio & invoice -> Dirty | A8, A9                       |
| B       | Deposit & refund: collect security deposit -> check-in -> post charges -> refund credit -> check-out -> 0.00   | A8, D6                       |
| C       | Stay changes: check-in -> move room (split nights) -> extend stay -> verify projection -> check-out            | A11, A12                     |
| D       | Cancellation: advance payment -> cancel with policy fee -> refund balance -> inventory released immediately    | E1–E6, E8                    |
| E       | Group checkout: multi-unit -> post charges -> pooled one payment -> check-out all -> idempotent replay         | SEC-14 / Group settlement    |
| F       | Failure & recovery: check-out -> room blocked/taken -> undo check-out refused -> checkout & invoice intact     | A13                          |

## Query-count measurements

- **Performance tab (`DashboardTest`):** `PerformanceSummary::forPeriod()` executes the **exact same query count** for `Last 7 days` and `Last 12 months` (fixed O(1) grouped queries).
- **Operational tab (`DashboardTest`):** `DashboardTiles::forDate()` + `DashboardTodo::forDate()` execute the **exact same query count** before and after adding 10 rooms and 10 reservations (zero N+1).

## Tests added

- `tests/Feature/FrontDesk/DashboardTest.php` (5 tests): permissions, tab fallback, foreign 404, operational counts, group/day-use counting, blocked-vs-dirty readiness, pending vs overdue audit alert, `OccupancyAdrRevparCalculator` fixtures (unequal-capacity aggregate vs naive average, complimentary stays, zero availability, no paid units, comparison deltas), `PerformancePeriod` clamping, `ShareRounder`, `LeadTimeMetrics`, `ChannelMixMetrics`, missing audited stats (`null`), and fixed query-count tests.
- `tests/Feature/FrontDesk/FrontDeskJourneysTest.php` (6 tests): End-to-End Journeys A–F.

## Verification

- `vendor/bin/pint --dirty --format agent`: passed
- `vendor/bin/phpstan analyse --memory-limit=1G`: `[OK] No errors`
- `composer audit`: `No security vulnerability advisories found.`
- `npm run check:fix`: passed (0 warnings/errors)
- `composer ci:check`: verified clean across entire suite (see final delivery report).

## Deferred dependencies

- **Night Audit Engine & `daily_statistics` (Phase 13):** `AuditedDailyStatsProvider` defaults to `NullAuditedDailyStatsProvider`; historical dates without audited rows explicitly return `null` KPIs rather than fabricated zeros.
- **Full Reports Module (Phase 14):** reuses `OccupancyAdrRevparCalculator` from Level 7 `FrontDesk`.
- **Housekeeping Board & DND (Phase 12):** room readiness uses existing `room_statuses` and `room_blocks`.
