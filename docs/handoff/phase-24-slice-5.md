# Phase 24 slice 5 — Deployment and rollback

## Built

- Added [Coolify Compose](../../compose.yaml), a PHP 8.5 FPM image, Nginx on private port 8080, Supervisor programs and an alternative cron entry.
- Added [deploy](../../scripts/deploy.sh), [rollback](../../scripts/rollback.sh) and shared release checks. A lock serializes releases. Rollback rebuilds the recorded previous commit and refuses migration changes without an explicit operator decision.
- Wrote the [deployment guide](../deploy.md) and [staging checks](../staging.md). Checked all 182 variable names from config and .env.example against the guide. No missing names.

## Ported from estatell

| estatell file                                          | Roommah file                    | Change                                                                                                         |
| ------------------------------------------------------ | ------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| docs/deployment/production_environment.md at 352deaf75 | compose.yaml and scripts/server | Kept Coolify, external PostgreSQL and Redis and private ingress. Used Nginx and FPM with supervised processes. |

## Left out

The owner handles provisioning, DNS, credentials, deployment and provider acceptance. No live configuration or guest data was copied.

## Fixed while porting

| ID or new | Problem                                             | Fix                                            | Test                                                     |
| --------- | --------------------------------------------------- | ---------------------------------------------- | -------------------------------------------------------- |
| New       | A failed build could reopen incomplete code         | Fail fast and stay in maintenance              | Injected npm exit 47                                     |
| New       | Previous code may be incompatible with a new schema | Require compatibility or recovery confirmation | Added a disposable migration marker and verified refusal |

## Behavior changes

Migrations run during explicit release. A single persistent checkout requires downtime. Horizon handles both Redis queues. The standalone worker is a fallback and cron replaces the supervised scheduler only on native hosts.

## Frontend contract

No route, prop, form, validation or frontend source changes. The existing GET /up health endpoint is the release probe.

## Results

Local checks on 2026-12-15 using separate PostgreSQL test databases.

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G --no-progress
{"tool":"phpstan","result":"passed","errors":0}
php artisan test --compact --parallel --processes=4
{"tool":"pest","result":"passed","tests":2029,"passed":2029,"assertions":21188,"duration_ms":395841}
composer audit
No security vulnerability advisories found.
```

- Disposable local Git origin and clone, PostgreSQL test database and isolated Redis. Deploy pulled 4316331, installed production dependencies, built assets, migrated 217 files, synced permissions, cached four resources, requested worker restarts and exited maintenance. No Horizon process was running. Rollback rebuilt 1639360 and reopened successfully.
- A second deploy stopped on the injected failure before migration. Maintenance stayed active. Unflagged rollback refused the migration delta. After confirming the marker had never run, --schema-compatible recovered the previous SHA. Stopped temporary Redis and removed the temporary clones.
- Bash syntax passed. Compose YAML and Supervisor INI parsed. Local FPM configuration test passed after substituting the macOS user and group for Debian's www-data.
- The [earlier restore drill](../restore.md) verified decryption and counts on a new database. The security register has no open entries. SEC-18 is deferred until Keyport exists.

## Open

Docker, Nginx and Supervisor were unavailable locally. Image build, proxy trust, container permissions, live process restarts and recovery against a changed production schema remain unverified. No server access or deployment occurred.

The owner must run Channex, Curlec test mode, TTLock, MyInvois and the two-user last-room race on staging. Record the date and non-sensitive references there before signing off. The local synchronized race passed.

## Audit

Verdict for phase 24 (slices 1 to 5): **PASS after fixes**. Reviewed commits `b00c444`, `0105550`, `9efceba`, `48a09cf` and `8c894dc` on 2026-12-15.

### Fixed during audit

- **Production lazy loads.** Slice 1 turned on `Model::shouldBeStrict()` in production. Any lazy load the tests missed would answer 500 to a guest. Production now logs `Lazy loading violation` with the model and relation instead. Missing and silently discarded attributes still throw. Test: `production logs a lazy load instead of failing the request`.
- **Production error logs had no stack.** Slice 3 replaces Laravel's default report in production and staging, and kept only class, file and line. The incident log now also keeps up to 20 frames of file and line, with paths relative to the app. It still drops messages and arguments, which can hold guest data. Test: `incident logs keep the location trail without the message`.
- **No scheduled backups.** `scripts/backup.sh` runs only during a release. `docs/deploy.md` now says to turn on daily scheduled PostgreSQL and storage backups in Coolify before go-live.

Both tests failed without their fix.

### Checked and accepted

- Route guards: every `p/` route needs `auth`, `property.access` and a `can:` gate. Public routes are throttled. Numeric parameters reject 19 and 20 digits. Channel management is admin only, so removing `channel.manage` breaks nothing.
- The real client IP reaches PHP through nginx `real_ip`, so the IP limits apply per guest, not per proxy.
- Batching package inclusions keeps the property check. The two new partial indexes match the readiness queries.
- Deploy refuses a dirty checkout, the wrong database or an unexpected branch. Rollback refuses changed migrations unless the operator confirms them. Horizon is the only worker. The fallback `queue` program does not start automatically.

### Carried

- The local `.git/roommah-guard.py` pre-commit hook still checks phase 14 scope. It is not in the repository. Update it or remove the hook entry from `.git/config`.
- Two identical `Content-Security-Policy` headers are sent, one from nginx and one from the app. This is harmless.
- `PackageBookingRequest::booking()` calls `abort_unless` for the facilities permission. It works, but the check belongs in `authorize()`.

### Not verified

Staging: Docker build, Coolify proxy IP, real alert mail, the provider sandboxes and the two-user race on staging. The owner runs these.
