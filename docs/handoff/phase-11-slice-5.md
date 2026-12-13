# Handoff: Phase 11, Slice 5 — Stay View and Timeline

- **Starting SHA:** `7b7c08988863b6436aaf74e5cdcd75bb07d969be` (Slice 4 HEAD: `c663a32`)
- **Branch:** `main`
- **Commit:** pending

## What was built

Backend read models, occupancy calculators, lightweight version polling, folio peek, and property-scoped timeline settings for both **Timeline View** and **Room View**.

### Relevant estatell source files

- `docs/18-front-desk/03-stay-view.md`, `docs/18-front-desk/07-timeline-editing.md`
- `app/Services/StayView/StayViewQuery.php`, `StayFolioPeek.php`
- `app/Http/Controllers/FrontDesk/StayViewController.php`

### Roommah implementation paths

- **Migration & Model:**
    - `database/migrations/2026_12_13_020001_create_timeline_settings_table.php` (`timeline_settings` with unique `property_id`, CHECK constraints on `occupancy_position IN ('top','bottom')` and `occupancy_rows IN ('total','split','both')`, nullable `default_rate_plan_id` FK with `nullOnDelete()`).
    - `App\Models\FrontDesk\TimelineSetting` (read-only `forProperty()` returns unsaved defaults without mutating on GET).
- **Enums (`app/Enums/FrontDesk/`):** `OccupancyPosition`, `TimelineOccupancyRows`, `StayViewGrouping`, `RoomDayState`.
- **Action:** `App\Actions\FrontDesk\UpdateTimelineSettings` (validates active property rate plan, upserts settings, logs `timeline_settings.updated`).
- **Services (`app/Services/FrontDesk/StayView/`):**
    - `StayViewQuery` (fixed-query-count `window()`, `rows()`, `stays()` — private rooms vs dorm beds without double counting, split stay segments on room moves, `unassigned-{roomTypeId}` lane segments, permission-filtered guest names and balance-due flag).
    - `StayViewOverlays` (`dayUses()`, `blocks()` with `rooms.block`-gated notes, and `rates()` via `RateCalendarService`, excluding `DayUse` pricing basis).
    - `StayViewOccupancy` (zero-query per-night `total`, `private_rooms`, and `shared_dorms` inventory/blocked/available/sold/free/occupancy_percent, counting unassigned nights in their room type's sell unit).
    - `StayViewVersion` (lightweight aggregate version token for polling).
    - `StayFolioPeek` (delegates to `ReservationFolioProjection`).
- **HTTP & Routes:**
    - `App\Http\Controllers\FrontDesk\StayViewController` (`timeline`, `rooms`, `version`, `folio`, `updateSettings`)
    - `App\Http\Requests\FrontDesk\StayViewTimelineRequest` (default 14 days, max 30 days clamped, strict `Y-m-d`), `StayViewRoomsRequest`, `UpdateTimelineSettingsRequest`.
    - `routes/staff/stay-view.php` (registered in `routes/web.php`).

## Source behavior preserved & intentional changes

- Preserved private room vs shared dorm bed row separation (no double counting), split stay segments after room moves, `unassigned-{roomTypeId}` lane segments, day-use markers, open room blocks, rate calendar alignment, and permission filtering (`front-desk.view`, `reservations.view`, `guests.view`, `rooms.block`, `settings.manage`).
- All timeline editing operations reuse existing audited Actions and routes (`reservations.units.assign`, `.move`, `.move-stay`, `.dates-preview`, `.dates`, and `rooms.blocks.*`).
- Placed StayView services under `App\Services\FrontDesk\StayView\` to respect Roommah's `ModuleDirectionTest` Level 7 `FrontDesk` boundary.

## Migrations, permissions, and routes

- **Migration:** `database/migrations/2026_12_13_020001_create_timeline_settings_table.php`
- **Permissions:** reuses `front-desk.view`, `reservations.view`, `reservations.manage`, `guests.view`, `rooms.block`, `rates.manage`, `front-desk.waive-fees`, `settings.manage`.
- **Routes (`routes/staff/stay-view.php`, `auth`, `property.access`):**

| Method & URI                                                  | Route name                    | Permission                             | Behavior                                                                                                                           |
| ------------------------------------------------------------- | ----------------------------- | -------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| `GET /p/{property:code}/front-desk/timeline`                  | `front-desk.timeline`         | `front-desk.view`                      | Inertia `front-desk/timeline` with window, rooms, stays, dayUses, blocks, rates, occupancy, timelineSettings, options, permissions |
| `GET /p/{property:code}/front-desk/rooms`                     | `front-desk.rooms`            | `front-desk.view`                      | Inertia `front-desk/rooms` for single date (stays loaded from date-1 to include departures)                                        |
| `GET /p/{property:code}/front-desk/timeline/version`          | `front-desk.timeline.version` | `front-desk.view`                      | JSON `{ version, from, to }` lightweight polling token                                                                             |
| `GET /p/{property:code}/front-desk/stays/{reservation}/folio` | `front-desk.stays.folio`      | `front-desk.view`, `reservations.view` | JSON `ReservationFolioProjection` money summary (404 on foreign reservation)                                                       |
| `PUT /p/{property:code}/settings/timeline`                    | `settings.timeline.update`    | `settings.manage`                      | Validates and persists `timeline_settings`                                                                                         |

## Performance & query-count measurements

- Fixed query count verified by `tests/Feature/FrontDesk/StayViewTest.php`:
    - Small fixture (2 rooms, 1 stay) vs large fixture (20 rooms, 18 stays, 14-day window): **identical query count** across `window()`, `rows()`, `stays()`, `dayUses()`, `blocks()`, and `rates()` (O(1) bounded queries; zero N+1).
    - Lightweight `StayViewVersion::forWindow()` executes 4 indexed aggregate queries.
    - Note: Production p95 latency (<200ms page props, <50ms polling) and gzipped 100-room payload size (~60 KB) require production-scale load testing against deployed infrastructure; local feature test confirms fixed query count.

## Tests added

- `tests/Feature/FrontDesk/StayViewTest.php` (4 tests, 74 assertions):
    - Private room vs dorm bed inventory (no double counting), split stay segments after `MoveUnit`, unassigned lane, day-use markers, room blocks, and per-night occupancy math.
    - Guest, folio, and block-note permission filtering, cross-property 404 isolation, malformed date 422 handling, and version token mutation detection.
    - Timeline settings permissions (403), foreign rate plan rejection (422), and valid save.
    - Fixed query-count parity between small and large fixtures.

## Verification

- `vendor/bin/pint --dirty --format agent`: passed
- `vendor/bin/phpstan analyse --memory-limit=1G`: `[OK] No errors`
- `php artisan test --compact --parallel`: `898 passed (6,844 assertions)`
- `composer audit`: `No security vulnerability advisories found.`
- Latest GitHub Actions run checked before push: `49058865645` (`in_progress`).

## Deferred dependencies

- **Housekeeping Do-Not-Disturb (Phase 12):** `do_not_disturb` defaults to `false` until Phase 12 adds housekeeping DND state.
- **Package plans (later phase):** `is_package_plan` defaults to `false` until package rate plans are introduced.
- **Facilities section on Timeline (later phase):** omitted as out of scope for Phase 11.
