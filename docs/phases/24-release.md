# Phase 24: Release hardening

Ready for real guests and real money.

## Read

- `docs/security.md`, estatell `docs/deployment/production_environment.md`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice           | Build                                                                                                                                 |
| --- | --------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Security review | Every open row in `security.md`. The endpoint checklist on every route in `php artisan route:list`. Secret scan. Headers and cookies. |
| 2   | Load and data   | A property with 100 rooms and two years of bookings. Slow query log. Missing indexes. Fixed query counts.                             |
| 3   | Operations      | Backups with a tested restore, Horizon, scheduler, failed-job alerts, error tracking, log retention, health check, file storage.      |
| 4   | Clean up        | Remove unused code, config, permissions and packages. Check the cut list again.                                                       |
| 5   | Deploy          | Staging, test keys, real integrations in sandbox, deploy and rollback steps.                                                          |

## Watch out

- `CACHE`, `SESSION` and `QUEUE` use Redis in production. `APP_DEBUG` is false.
- Losing the encryption keys loses guest documents. Back them up apart from the data.
- Deploying, publishing and spending money need the owner's yes.

## Must be tested

- Full test suite
- Restore a backup into an empty database
- Two-user booking race on staging

## Done when

The owner signs off. No open row in `security.md`.
