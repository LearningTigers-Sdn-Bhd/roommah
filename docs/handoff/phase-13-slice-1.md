# Phase 13 slice 1: Audit runner and recovery

## Built

- Claim the exact current date in a transaction. Lock property, date, then audit. An explicit resume matches the failed attempt and rotates its owner token without replacing the audit.
- Execute claim, missed arrivals, overdue departures, room charges, scheduled add-ons, housekeeping, statistics and rollover in that order. Each item commits with its cursor, counts and refusal history. Completed steps do not rerun.
- A PostgreSQL session advisory lock excludes other runners across item commits. A killed worker releases it when its database connection closes. Staff recovery must match the persisted attempt. Recovery first records the interrupted step as Failed, then resumes it. It cannot take a held lock. Run on direct PostgreSQL connections or session pooling, not transaction pooling.
- A systemic throwable fails the step and audit; the date stays Auditing. User-facing errors store only a stable code. The close transaction requires completed steps and a persisted snapshot, and closes, opens the next day and marks completion atomically.
- Added `night_audits`, `night_audit_steps`, `night_audit_exceptions`. Composite property FKs maintain ownership; unique business-date audit, partial unique active audit per property, unique step and partial unique exception per step and item. State, timestamps, counts and reason checks; lookup indexes for property, actor and unresolved history. Preserved the existing one-current-date constraint.
- Settings defaults: `auto_audit_enabled=false`, `audit_time=02:00`, `missed_arrival_policy=keep_as_late_arrival`, `overdue_departure_policy=block`. Added `night-audit.run`, `.force`, `.receive-report` to Owner and Manager through additive permission sync.

## Ported from estatell

Pinned `352deaf75`: `docs/20-night-audit/01–05`, `Actions/NightAudit/{ClaimBusinessDate,RunNightAudit,NightAuditResult,RecordAuditException,Steps/*}`, `Jobs/PostRoomChargesJob`, audit enums/models and `2026_10_07_050842_create_night_audits_tables.php`; `NightAuditRunTest` and `DayUseNightAuditTest`. Roommah uses audited Front Desk and Folio pricing, routing, and actions. `RunAuditSteps` processes units synchronously; `AuditProgress` and `CloseAndOpenNext` own the state transitions.

## Left out

Facilities, accounting, point of sale and external results. No operational route or queue binding until statistics exist; a runner cannot resolve without a snapshot implementation. Runner tests exercise that boundary with a test-only implementation.

## Fixed while porting

| Problem                                                         | Fix                                                                                                                                                                                  | Test                        |
| --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------- |
| Open-only folio guard conflicts with owned audit postings       | Lower-level `AuditingDate` contract, server-only `AuditOwnership` verifies property, date, status, attempt and token under row locks. No fallback to a newer date. No client bypass. | `PostingGuardTest`          |
| Raw charge writer and policy fee could accept an unchecked date | Lock writable posting date before writing or opening a fee folio. Keep historical service dates.                                                                                     | `PostingGuardTest`          |
| Raw exceptions and lost partial-work history                    | Persist safe codes, commit each item's result with its cursor; abort step on infrastructure errors.                                                                                  | `RunNightAuditTest`         |
| Dorm summary could be dirtied without updating occupied beds    | Update only eligible occupied inventory under housekeeping locks and reuse dorm aggregation.                                                                                         | `OvernightHousekeepingTest` |

## Behavior changes

- Refuse an extension that would leave tonight unassigned. Existing extension rules still choose dates, rates, taxes and availability. Never extend day use or earlier departures.
- Refuse a stale start or resume rather than picking up the next date. Preserve exception history instead of deleting exceptions when a step is restarted.

## Frontend contract

No new HTTP endpoints or frontend files. Internal refusals include `no_business_date`, `already_running`, `stale_business_date`, `stale_audit`, `reason_required`, `business_date_not_ended`, `blocked_by_readiness`, `audit_forbidden`, `audit_not_due` and `property_not_live`.

## Results

- PostgreSQL `ClaimRaceTest`: 3 passed, 33 assertions. Two processes begin transactions before continuing; two Owners, Manual versus Scheduled, and two resumes each produce one claimant and one `already_running` refusal.
- `vendor/bin/pint --dirty --format agent`: formatting applied.
- `vendor/bin/phpstan analyse --memory-limit=1G`: zero errors.
- `php artisan test --compact`: 979 passed, 8,790 assertions.
- `composer audit`: no security vulnerability advisories.
- `npm run check`: formatting passed; zero lint warnings or errors.
- `npm run types:check`: passed.
- `composer ci:check`: passed.

## Open

Readiness and resolution API, actual persisted snapshot and dashboard binding, scheduling and notifications, complete failure-equivalence and unattended-week tests belong to subsequent slices. No owner decision required.
