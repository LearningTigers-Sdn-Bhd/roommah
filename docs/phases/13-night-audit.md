# Phase 13: Night audit

Close the day safely, automatically.

## Read

- estatell `docs/20-night-audit/02` to `05`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/NightAudit`, `Services/NightAudit` (what is left after phases 02 and 08)
- `Jobs/RunNightAuditJob`, `Console/Commands/DispatchScheduledAudits`

## Tables

`night_audits`, `night_audit_steps`, `night_audit_exceptions`, `daily_statistics`, `daily_revenue`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice      | Build                                                                                           |
| --- | ---------- | ----------------------------------------------------------------------------------------------- |
| 1   | Run        | Claim the date, run steps in order, resume after a failure, open the next date.                 |
| 2   | Readiness  | What blocks, what warns, fixes in place, forced run with a reason.                              |
| 3   | Statistics | Daily numbers, also per room type. Include estatell's newer `daily_room_type_statistics` table. |
| 4   | Schedule   | Runs per property at its local time, result notification.                                       |

## Watch out

- A run stopped at any step and started again must give the same ledger.
- Time zones: use the property's zone, including the hour when the date changes.
- Two runs at once: only one may claim the date.
- Leave out POS shift checks and the accounting journal.

## Must be tested

- Fail each step in turn, resume, and compare the ledger with a clean run
- Two starts at once: one is refused
- A forced run without a reason is refused

## Done when

A property closes a week of days with no person involved.
