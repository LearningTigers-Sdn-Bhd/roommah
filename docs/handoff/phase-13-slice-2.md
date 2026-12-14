# Phase 13 slice 2: Readiness and manual operations

## Built

- Read-only sheet shows seven grouped checks. Unassigned in-house nights block; missed arrivals, overdue departures, open checked-out folios, unbilled master/third-party folios, credit held on finished bookings and carried exceptions warn. Folio totals come from ledger sums; no balance is stored or settled by this read.
- Explicit force authorization plus reason. Both dispatch and the transaction that claims the date recheck the property, target, local calendar date, readiness and permissions. Force only bypasses blockers. Resume matches the expected attempt and skips the new-run gate.
- Staff can assign, mark no-show or extend using existing Actions. Retry posts the original night to the current writable date, or verifies the original posting and resolves without writing money. Dismissal requires a reason and never touches the ledger.
- Existing general settings routes read and write `auto_audit_enabled`, `audit_time`, `missed_arrival_policy`, `overdue_departure_policy` through `PropertySettingData` and `UpdatePropertySettingsRequest`. No new settings table or permissions beyond Slice 1.

## Ported from estatell

| Source at `352deaf75`                                                                                   | Roommah                                                                                        | Change                                                                |
| ------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- |
| `docs/20-night-audit/02-readiness-panel.md`, `AuditReadiness`, `ReadinessAdvice`, `ReadinessItem`, DTOs | `AuditReadiness`, `ReadinessFolios`, `AuditExceptions`, `AuditPanel` and `app/Data/NightAudit` | Bounded queries and one group per reservation and check.              |
| `NightAuditController`, NightAudit Form Requests, `routes/night-audit.php`                              | `routes/staff/night-audit.php`, `NightAuditController`, `AuditExceptionController`             | Scoped JSON endpoints; intended date and resume attempt are explicit. |
| `RunAuditFix`, `RetryRoomCharge`, `DismissAuditException`                                               | Same Action names                                                                              | Lock and recheck eligibility; verify replay source identity.          |
| `AuditReadinessTest`, `NightAuditSheetTest`, `DismissAuditExceptionTest`, `DayUseNightAuditTest`        | NightAudit feature tests                                                                       | Exercise real tenant, permission, ledger and PostgreSQL behavior.     |

## Left out

Excluded facility and package fixes, PDF and future modules. No frontend files.

## Fixed while porting

- Request bodies cannot select a foreign date, claim the next day on replay, or authorize force. Malformed identifier, array input and midnight tests cover refusals.
- Locked exception resolution prevents racing retries and retry versus dismissal. A scoped replay must match the original `unit_night` source and service date. Stale arrival/departure exceptions disappear from the read panel and are resolved at the next audit, not deleted.
- Front Desk test fixtures now select cash and card by exact type. Merely checking reference requirements sometimes selected an online or OTA method, which caused unrelated checkout scenarios to fail nondeterministically. Checkout behavior and assertions are unchanged.
- An interrupted attempt is identified read-only by PostgreSQL lock state. An authorized manual job may recover it only after obtaining the actual runner lock and matching the attempt.

## Behavior changes

- A mixed group retains every unit and every exception. The backend does not include guest names. Open amounts are decimal strings, not floating-point values.
- Manual requests enqueue the intended date ID; replaced/stale submissions do not roll forward. Slice 2 serves readiness and recovery data, but rejects queue submission with `audit_unavailable` (503) until the real snapshot writer is installed.

## Frontend contract

Audit base path: `/p/{property:code}/night-audit`. All routes require `auth`, `property.access`, Live status, and `night-audit.run`. JSON; no Inertia audit page. Send `Accept: application/json`.

| Method and suffix                      | Route name                       | Payload / response                                                                                                                                                                                          | Extra permission                 |
| -------------------------------------- | -------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------- |
| GET `/`                                | `night-audit.show`               | `AuditPanelData`                                                                                                                                                                                            | None                             |
| POST `/run`                            | `night-audit.run`                | `business_date_id` positive integer; optional boolean `force`, `reason` (trimmed, max 500, mandatory when forced), or positive `resume_attempt` instead of force fields. 202 `{accepted, business_date_id}` | `night-audit.force` when forcing |
| GET `/results/{audit}`                 | `night-audit.result`             | `AuditRunData` by property-scoped audit ID                                                                                                                                                                  | None                             |
| POST `/reservations/{reservation}/fix` | `night-audit.fix`                | `fix` = `assign`, `no-show`, `extend`; optional `unit_id` within reservation. `{processed, refusals: {unitId: {code, message}}}`                                                                            | `reservations.manage`            |
| POST `/exceptions/{exception}/retry`   | `night-audit.exceptions.retry`   | No fields; `{resolved, replayed, line_id}`                                                                                                                                                                  | `reservations.manage`            |
| POST `/exceptions/{exception}/dismiss` | `night-audit.exceptions.dismiss` | Nonblank `reason`, max 1000; `{resolved}`                                                                                                                                                                   | None                             |

`AuditPanelData` fields: `business_date` (`id`, `date`, `status`) or null, `local_date`, `local_time` (ISO 8601 with offset), `status` (`no_business_date`, `not_ended`, `blocked`, `ready`, `running`, `interrupted`, `failed`), `blocker_count`, `warning_count`, `groups`, `audit`, `previous_result`, `next_scheduled_close`, `permissions` (`run`, `force`, `manage_reservations`), `execution_available`, `can_run`, `can_force`, `can_resume`. Counts are group counts. Each group has `check`, `severity`, `label`, `reservation_id`, `detail`, `entries`, `allowed_actions`, `amount`, `currency`. Entries preserve `reservation_unit_id`, `folio_id`, `exception_id`, `audit_date`, `exception_code`, amount, text and actions. Use existing reservation, folio, check-in and checkout routes for link/dialog actions.

`AuditRunData`: `id`, `business_date_id`, `business_date`, `trigger`, `status`, `attempt`, `run_by`, `actor_name`, `forced`, `force_reason`, `started_at`, `completed_at`, `steps`, `exceptions`. Steps follow enum order and include `step`, nullable `status`, processed/failed counts, timestamps and sanitized `code`. Exceptions include `id`, `step`, `type`, unit/add-on IDs, `code`, `message`, `resolved_at`, `resolved_by`, `resolution_reason`. Owner tokens and raw errors are not exposed.

Expected failures use `{error: {code, message}}`; field validation returns 422 `{message, errors}`. Run: `business_date_not_ended`, `blocked_by_readiness`, `no_business_date`, `reason_required`, `already_running`, `stale_business_date`, `stale_audit`, `audit_forbidden`, `audit_unavailable`. Fix: `stale_audit_item` or per-unit refusal. Retry: `exception_not_retried`, invalid source/replay, or posting refusal. Dismiss: `exception_not_open` or reason validation. Foreign targets and malformed path IDs return 404; missing permissions return 403.

## Results

- Focused Night Audit, property settings and stay changes: 66 passed, 516 assertions. Readiness query count stayed fixed as folio/unit inventory and carried exceptions grew. Query log confirmed readiness issued only SELECTs.
- Independent PostgreSQL transactions raced retry/retry and retry/dismiss. One transaction resolved the row; no double posting or duplicate resolution activity.
- `vendor/bin/pint --dirty --format agent`: passed.
- `vendor/bin/phpstan analyse --memory-limit=1G`: zero errors.
- `php artisan test --compact`: 1,013 passed, 9,037 assertions.
- `composer audit`: no security vulnerability advisories.
- `npm run check` and `npm run types:check`: passed.
- Checkout regression after fixture correction: 12 passed, 138 assertions.
- `composer ci:check`: passed after the fixture correction, 1,013 tests, 9,037 assertions.

## Open

Real snapshot and dashboard history unlock execution in Slice 3. Scheduled dispatch and results delivery in Slice 4. No owner decision required.
