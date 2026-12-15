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
