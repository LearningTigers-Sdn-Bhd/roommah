# Phase 13 slice 4 — Scheduling and result delivery

## Built

The command `night-audit:dispatch-scheduled` runs every five minutes on one scheduler server without overlapping. It reads open dates in batches of 100 for live properties with automation enabled. Each job carries the intended business date ID. A refusal leaves the date open for another tick. Staff resume failed audits explicitly.

The existing claim still locks and checks the date, settings, trigger and readiness at execution. No schedule may force a run. The scheduled job uses the same posting and recovery path as manual runs.

## Ported from estatell

| Pinned source                                                                                  | Roommah                                                                                 | Change                                                                                                                       |
| ---------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Console/Commands/DispatchScheduledAudits, Services/NightAudit/DueAudits, Jobs/RunNightAuditJob | DispatchScheduledAudits, routes/console.php and existing DueAudits and RunNightAuditJob | Batched dispatch and per-property failure isolation. The scheduled time belongs to local D+1.                                |
| Actions/NightAudit/NotifyNightAuditResult, Jobs/NotifyNightAuditResultJob                      | AuditProgress, CloseAndOpenNext, NotifyNightAuditResultJob                              | Capture attempt, failed step, reason and grouped exception counts before dispatch after commit.                              |
| Services/NightAudit/AuditResultSummary and audit notifications                                 | AuditResultSummary, AuditExceptionAdvice, NightAuditResultNotification                  | Use the property notification channels, preferences and delivery-time authorization.                                         |
| Services/Reports/DailyRevenueQuery                                                             | DailyRevenueQuery                                                                       | Match the parent charge for adjustment lines including custom discounts. Exclude the opening balance code and payment lines. |

## Left out

The reports packet, city ledger receipts and meal planning belong to later phases. Nothing was deployed. Production requires the scheduler, queue workers and shared locks.

## Fixed while porting

| Problem                                                     | Fix                                                      | Evidence                                                                                                        |
| ----------------------------------------------------------- | -------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Resuming changes the same audit row before queued mail runs | Capture the outcome per attempt                          | ScheduledAuditTest delivers both attempts after recovery                                                        |
| A failed send could affect closing                          | Separate dispatch after commit and log dispatch failures | ScheduledAuditTest verifies the completed audit and successor survive a transport exception                     |
| An interrupted step could affect ledger totals              | Reuse checkpoints and PostgreSQL transactions            | AuditRecoveryTest fails each of eight checkpoints and compares the resumed ledger and statistics to a clean run |
| A property-specific discount could be missed                | Attribute adjustment lines by parent code                | RevenueReconciliationTest exercises custom discounts and separates tax, cash, refunds and day use               |

## Behavior changes

The scheduler skips failed dates until staff resume them. Missing spring-forward times follow the timezone library's normalization. For New York, 02:30 becomes 03:30 on the spring transition date. The autumn test verifies the first 01:30. The database claim prevents a second close.

One notification class handles three distinct preference types. A delayed failure message refers to its original attempt. Exception guidance uses the same wording as the staff panel.

## Frontend contract

No new HTTP endpoints or permission changes. Existing notification settings now include `night_audit_completed` and `night_audit_exceptions` for `night-audit.receive-report`, and `night_audit_failed` for `night-audit.run`. All three support mail and database preferences. Inbox fields are `title`, `body` and `url`. The link opens `GET /p/{property:code}/night-audit` with the existing run permission check.

## Results

- The targeted architecture, Night Audit and notification tests passed 130 tests and 1,061 assertions. Seven simulated local days closed automatically with real posting, add-ons, daily totals, one current date, dashboard rows and seven notification dispatches. Notification delivery used test doubles.
- Recovery coverage includes all eight step boundaries, failures during item processing, concurrent claims, stale work, force gating and rollback. The clean-run comparison excludes incidental IDs and normalizes regenerated unit-night sequence numbers.
- Pint passed. PHPStan reported zero errors. Composer audit found no security advisories.
- composer ci:check passed 1,033 tests and 9,227 assertions, including npm check and TypeScript. The additional custom discount and morning summary regression passed separately with 5 assertions.

## Open

External mail delivery and a production worker fleet were outside the test environment. The auditor owns the phase verdict and tracker update.
