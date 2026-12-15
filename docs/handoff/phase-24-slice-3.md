# Phase 24 slice 3: Operations

## Built

- Added private-mode backup and local restore scripts. See [the recovery runbook](../restore.md) for separate key custody, prerequisites and the completed drill.
- Production requires Redis for cache, sessions, queues and lock jobs. Startup refuses debug, missing app or guest keys and unsafe retry timing. Composer package discovery can run before provisioning.
- Horizon consumes default and door-locks. Its 660-second timeout covers the 600-second channel jobs. Redis retries after 720 seconds. Horizon takes snapshots every five minutes.
- Confirmed the existing schedule includes night audits, identity and assistant purges, channel pulls and booking refund retries. The default daily log retains 14 files.
- Laravel reports exceptions and failed jobs with a reference, class and location. Active platform admins receive synchronous mail, deduplicated for 15 minutes per incident. Mail and cache failures fall back to a redacted error log entry.

## Ported from estatell

No code copied. Used the deployment guide as an operations checklist.

## Left out

No paid service, provider account or deployment. The operator must provision separate encrypted backup destinations and schedule consistent copies. Local storage uses storage/app/private.

## Fixed while porting

The Redis retry window was shorter than the longest job timeout. Slow-query logging now captures its daily channel before tests replace the log facade.

## Behavior changes

Unsafe production configuration stops boot. The health endpoint now checks PostgreSQL, Redis, queue size access and local storage permissions. It does not prove that a worker has executed a job.

## Frontend contract

GET /up is named health. Public, 60 requests per minute. Returns only an ok boolean with HTTP 200 or 503. No forms or Inertia props.

## Results

- Pint passed. PHPStan reported zero errors. Composer audit found no security vulnerability advisories.
- Full parallel suite passed. 2,026 tests and 21,229 assertions. OperationsTest passed 11 cases.
- Both scripts passed Bash syntax checks. A fresh local database restored 7,300 stays, 7,300 payments and 730 audits. Both checksums, decryption and HMAC verification passed.
- Checked route and scheduler output. No scheduled jobs were dispatched manually.

## Open

No live Redis outage, real alert delivery, remote storage restore or staging worker check. Tests fake the alert transport and Redis health response.
