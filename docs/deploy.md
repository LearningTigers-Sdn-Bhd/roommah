# Roommah deployment

The owner runs releases. Use one persistent checkout and one web container per environment. This is an in-place release with downtime. Rehearse on [staging](staging.md) before opening production.

## First installation

1. Prepare a Linux host with Coolify and Docker Compose, private PostgreSQL and Redis services, and separate encrypted persistent storage per environment. Allow PostgreSQL migrations in the app schema and have the DBA enable `btree_gist`. Use PostgreSQL 18 for parity with the restore drill. Use persistent Redis with no eviction and logical databases 0 and 1. Keep all database ports private. Size memory for 12 FPM children, 10 production Horizon processes and the asset build. Adjust after measuring peak usage.
2. Connect Coolify to the repository using the Docker Compose build pack and root [compose.yaml](../compose.yaml). Disable automatic releases. Set the first two variables below in Coolify. The build context is only [scripts/server](../scripts/server). Keep its source separate from the persistent runtime clone. From that source, with the same variables exported, run `docker compose config --quiet` and `docker compose build web`. The image tests Nginx and FPM configuration. Rebuild and replace the container under a traffic block when the image, proxy IP or process files change. Retain the previous image digest.
3. Assign the HTTPS domain to web port 8080 in Coolify. Publish no host ports. Only Traefik may reach Nginx. Redirect HTTP at the edge, restrict accepted hosts and overwrite forwarded addresses with the verified client IP. If using Cloudflare, use strict TLS to the origin and trust its headers only from its network. Disable caching on dynamic routes. Keep ingress closed through setup. Check HTTPS and client IP attribution before relying on rate limits.
4. Clone the approved main commit over HTTPS onto the host at ROOMMAH_ROOT, including Git history. Set origin to a read-only remote. Provide a noninteractive credential helper to the container's deploy account outside the clone. Keep credentials out of URLs. Check IDs with `docker compose run --rm --no-deps web id deploy` and `id www-data` inside the image. Give deploy ownership of code and Git metadata. Allow www-data to read code and write only storage and bootstrap/cache. Use shared www-data group, setgid directories and inheritable ACLs for both users on these writable trees. Restrict private storage, logs, .env and cached config to those identities. Use mode 2770 on bootstrap/cache to keep regenerated config private while preserving group writes via ACLs. Allow Nginx to read public assets. Keep .git private to deploy. Confirm the deploy shell can run `git ls-remote origin refs/heads/main` without a prompt.
5. Mount the PostgreSQL CA at each runtime user's libpq trust path (`~/.postgresql/root.crt`, including www-data) and use the matching database hostname. Use an isolated encrypted network or TLS tunnel to Redis. Provide registry and build asset access. Restrict outbound provider access by environment. Configure container log rotation and restricted access, including proxy errors which may contain URLs.
6. Materialize the environment from the vault into the runtime clone's ignored `.env` as deploy:www-data mode 0640. The container reads this file for CLI and FPM. Avoid duplicate Coolify runtime overrides. Use a fresh database and empty app storage with storage/app/private present. Keep the web service stopped. Open a one-off shell with `docker compose run --rm --no-deps --user deploy -e HOME=/home/deploy web bash`. Confirm the working directory is /srv/roommah, the active group permissions allow cache writes and the checkout is clean.

Run once inside that shell. For staging, change the export to `export APP_ENV=staging DB_DATABASE=roommah_stage` before running any command. Substitute the owner's email. The general database seeder creates a test user, so run only these catalogues.

```bash
set -eu
export APP_ENV=production DB_DATABASE=roommah_prod
composer install --no-dev --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
php artisan storage:link
scripts/deploy.sh
php artisan db:seed --class=AmenitySeeder --force
php artisan db:seed --class=SiteTemplateSeeder --force
php artisan db:seed --class=OtaChannelSeeder --force
php artisan platform:create-admin owner@example.com --name=Owner
```

Never link private storage. Exit the shell, start web in Coolify and verify the release below. Enrol the owner in 2FA. Keep provider features disabled until credentials and acceptance checks are complete.

## Environment inventory

Examples use reserved domains. Replace descriptions with the relevant value. Each name in a grouped row uses the indicated setting, with distinct credentials for each secret. Omit means leave the variable absent and retain the repository default or inactive driver. Only VITE_APP_NAME is intended for the browser. Use the first two names for Compose only.

| Variables                                                                                                                                                             | Production                                | Staging                                        |
| --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------- | ---------------------------------------------- |
| `ROOMMAH_ROOT`                                                                                                                                                        | /srv/releases/roommah                     | /srv/releases/roommah-stage                    |
| `ROOMMAH_TRUSTED_PROXY`                                                                                                                                               | private Traefik IP                        | staging proxy IP                               |
| `APP_NAME`, `VITE_APP_NAME`, `MAIL_FROM_NAME`                                                                                                                         | Roommah                                   | Roommah-Staging                                |
| `APP_ENV`                                                                                                                                                             | production                                | staging                                        |
| `APP_URL`, `BOOKING_SITE_URL`                                                                                                                                         | https://rooms.example.com                 | https://stage.example.com                      |
| `APP_KEY`, `GUEST_INDEX_KEY`, `PASSKEYS_USER_HANDLE_SECRET`                                                                                                           | three independent vault values            | three different test values                    |
| `APP_PREVIOUS_KEYS`                                                                                                                                                   | prior vault keys during rotation only     | prior staging keys only                        |
| `APP_DEBUG`, `MYINVOIS_FAKE`                                                                                                                                          | false                                     | false                                          |
| `APP_MAINTENANCE_DRIVER`                                                                                                                                              | file                                      | file                                           |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`                                                                                                                                   | en                                        | en                                             |
| `BCRYPT_ROUNDS`                                                                                                                                                       | 12                                        | 12                                             |
| `AUTH_NEW_DEVICE_CHECK`, `PLATFORM_REQUIRE_ADMIN_2FA`, `SESSION_ENCRYPT`, `SESSION_SECURE_COOKIE`, `SESSION_HTTP_ONLY`, `ACTIVITYLOG_ENABLED`, `MEDIA_DOWNLOADER_SSL` | true                                      | true                                           |
| `DEMO_ADMIN_EMAIL`, `DEMO_ADMIN_PASSWORD`                                                                                                                             | unset                                     | demo admin sign-in, only for DemoSeeder        |
| `LOG_CHANNEL`                                                                                                                                                         | stack                                     | stack                                          |
| `LOG_STACK`                                                                                                                                                           | daily                                     | daily                                          |
| `LOG_DAILY_DAYS`                                                                                                                                                      | 14                                        | 14                                             |
| `LOG_LEVEL`                                                                                                                                                           | warning                                   | warning                                        |
| `LOG_DEPRECATIONS_CHANNEL`, `SESSION_DOMAIN`                                                                                                                          | null                                      | null                                           |
| `BROADCAST_CONNECTION`                                                                                                                                                | omit                                      | null (omit for framework default)              |
| `DB_CONNECTION`                                                                                                                                                       | pgsql                                     | pgsql                                          |
| `DB_HOST`                                                                                                                                                             | private database hostname                 | private staging database hostname              |
| `DB_DATABASE`                                                                                                                                                         | roommah_prod                              | roommah_stage                                  |
| `DB_USERNAME`                                                                                                                                                         | roommah_app                               | roommah_stage_app                              |
| `DB_PORT`                                                                                                                                                             | 5432                                      | 5432                                           |
| `DB_PASSWORD`, `REDIS_PASSWORD`                                                                                                                                       | respective production vault entries       | respective staging vault entries               |
| `DB_SSLMODE`                                                                                                                                                          | verify-full                               | verify-full                                    |
| `DB_URL`, `REDIS_URL`, `MAIL_URL`                                                                                                                                     | unset                                     | unset                                          |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `TTLOCK_QUEUE_CONNECTION`                                                                                        | redis                                     | redis                                          |
| `SESSION_LIFETIME`                                                                                                                                                    | 120                                       | 120                                            |
| `SESSION_PATH`                                                                                                                                                        | /                                         | /                                              |
| `SESSION_SAME_SITE`                                                                                                                                                   | lax                                       | lax                                            |
| `SESSION_COOKIE`                                                                                                                                                      | roommah_session                           | roommah_stage_session                          |
| `REDIS_CLIENT`                                                                                                                                                        | phpredis                                  | phpredis                                       |
| `REDIS_HOST`                                                                                                                                                          | private Redis endpoint                    | separate staging Redis endpoint                |
| `REDIS_PORT`                                                                                                                                                          | 6379                                      | 6379                                           |
| `REDIS_USERNAME`                                                                                                                                                      | production ACL user                       | staging ACL user                               |
| `REDIS_DB`                                                                                                                                                            | 0                                         | 0                                              |
| `REDIS_CACHE_DB`                                                                                                                                                      | 1                                         | 1                                              |
| `REDIS_QUEUE`, `MEDIA_QUEUE`                                                                                                                                          | default                                   | default                                        |
| `REDIS_QUEUE_CONNECTION`                                                                                                                                              | default                                   | default                                        |
| `REDIS_QUEUE_RETRY_AFTER`                                                                                                                                             | 720                                       | 720                                            |
| `REDIS_PREFIX`                                                                                                                                                        | rm_prod_                                  | rm_stage_                                      |
| `CACHE_PREFIX`                                                                                                                                                        | rm_prod_cache_                            | rm_stage_cache_                                |
| `HORIZON_PREFIX`                                                                                                                                                      | rm_prod_horizon:                          | rm_stage_horizon:                              |
| `HORIZON_NAME`                                                                                                                                                        | roommah-prod                              | roommah-stage                                  |
| `HORIZON_PATH`                                                                                                                                                        | horizon                                   | horizon                                        |
| `FILESYSTEM_DISK`, `MEDIA_DISK`, `MEDIA_CONVERSIONS_DISK`                                                                                                             | local                                     | local                                          |
| `IMAGE_DRIVER`                                                                                                                                                        | gd                                        | gd                                             |
| `MAIL_MAILER`                                                                                                                                                         | millionsend                               | smtp                                           |
| `MAIL_FROM_ADDRESS`                                                                                                                                                   | desk@example.com                          | desk@stage.example.com                         |
| `MAIL_HOST`                                                                                                                                                           | unset                                     | private mail sink                              |
| `MAIL_PORT`                                                                                                                                                           | unset                                     | 2525                                           |
| `MAIL_SCHEME`                                                                                                                                                         | unset                                     | smtp                                           |
| `MAIL_USERNAME`, `MAIL_PASSWORD`                                                                                                                                      | unset                                     | sink credentials if required                   |
| `MILLIONSEND_BASE_URL`, `MILLIONSEND_API_KEY`, `MILLIONSEND_WEBHOOK_SECRET`                                                                                           | provider URL and separate vault entries   | unset                                          |
| `CHANNEX_BASE_URL`                                                                                                                                                    | confirmed live API root ending /api/v1    | https://staging.channex.io/api/v1              |
| `CHANNEX_API_KEY`, `CHANNEX_GROUP_ID`, `CHANNEX_WEBHOOK_SECRET`                                                                                                       | live key, group and signing secret        | sandbox equivalents                            |
| `CHANNEX_PREVIOUS_WEBHOOK_SECRET`                                                                                                                                     | old signing secret only during rotation   | old sandbox secret only during rotation        |
| `CURLEC_BASE_URL`                                                                                                                                                     | https://api.razorpay.com/v1               | https://api.razorpay.com/v1                    |
| `CURLEC_ACCOUNT`                                                                                                                                                      | primary                                   | primary                                        |
| `CURLEC_REFUND_FEE`                                                                                                                                                   | 0.50                                      | 0.50                                           |
| `CURLEC_KEY_ID`, `CURLEC_KEY_SECRET`, `CURLEC_WEBHOOK_SECRET`                                                                                                         | live merchant vault entries               | unset                                          |
| `CURLEC_TEST_KEY_ID`, `CURLEC_TEST_KEY_SECRET`, `CURLEC_TEST_WEBHOOK_SECRET`                                                                                          | unset                                     | test merchant vault entries                    |
| `TTLOCK_BASE_URL`                                                                                                                                                     | account region URL                        | test region URL, e.g. https://euapi.ttlock.com |
| `TTLOCK_CLIENT_ID`, `TTLOCK_CLIENT_SECRET`                                                                                                                            | live app credentials                      | test app credentials                           |
| `MYINVOIS_PRODUCTION_URL`                                                                                                                                             | https://api.myinvois.hasil.gov.my         | https://disabled.invalid                       |
| `MYINVOIS_SANDBOX_URL`                                                                                                                                                | https://preprod-api.myinvois.hasil.gov.my | https://preprod-api.myinvois.hasil.gov.my      |

### Settings omitted in both environments

Leave these unset to retain the application defaults. This deployment does not use the alternate database, storage, mail or queue drivers.

- `ACTIVITYLOG_BUFFER_ENABLED`
- `APP_FAKER_LOCALE`, `APP_MAINTENANCE_STORE`
- `AUTH_GUARD`, `AUTH_MODEL`, `AUTH_PASSWORD_BROKER`, `AUTH_PASSWORD_RESET_TOKEN_TABLE`, `AUTH_PASSWORD_TIMEOUT`
- `AWS_ACCESS_KEY_ID`, `AWS_BUCKET`, `AWS_DEFAULT_REGION`, `AWS_ENDPOINT`, `AWS_SECRET_ACCESS_KEY`, `AWS_URL`, `AWS_USE_PATH_STYLE_ENDPOINT`
- `BEANSTALKD_QUEUE`, `BEANSTALKD_QUEUE_HOST`, `BEANSTALKD_QUEUE_RETRY_AFTER`
- `CACHE_STORAGE_DISK`, `CACHE_STORAGE_PATH`
- `DB_CACHE_CONNECTION`, `DB_CACHE_LOCK_CONNECTION`, `DB_CACHE_LOCK_TABLE`, `DB_CACHE_TABLE`, `DB_CHARSET`, `DB_COLLATION`, `DB_ENCRYPT`, `DB_FOREIGN_KEYS`, `DB_QUEUE`, `DB_QUEUE_CONNECTION`, `DB_QUEUE_RETRY_AFTER`, `DB_QUEUE_TABLE`, `DB_SOCKET`, `DB_TRUST_SERVER_CERTIFICATE`
- `DYNAMODB_CACHE_TABLE`, `DYNAMODB_ENDPOINT`
- `FORCE_MEDIA_LIBRARY_LAZY_LOADING`
- `HORIZON_DOMAIN`
- `LOG_DEPRECATIONS_TRACE`, `LOG_PAPERTRAIL_HANDLER`, `LOG_SLACK_EMOJI`, `LOG_SLACK_USERNAME`, `LOG_SLACK_WEBHOOK_URL`, `LOG_STDERR_FORMATTER`, `LOG_SYSLOG_FACILITY`
- `MAIL_EHLO_DOMAIN`, `MAIL_LOG_CHANNEL`, `MAIL_SENDMAIL_PATH`
- `MEDIA_PREFIX`, `MEDIA_TEMPORARY_URL_DEFAULT_LIFETIME`
- `MEMCACHED_HOST`, `MEMCACHED_PASSWORD`, `MEMCACHED_PERSISTENT_ID`, `MEMCACHED_PORT`, `MEMCACHED_USERNAME`
- `MYSQL_ATTR_SSL_CA`
- `PAPERTRAIL_PORT`, `PAPERTRAIL_URL`
- `PENNANT_STORE`
- `PHP_CLI_SERVER_WORKERS`
- `POSTMARK_API_KEY`, `POSTMARK_MESSAGE_STREAM_ID`
- `QUEUE_CONVERSIONS_AFTER_DB_COMMIT`, `QUEUE_CONVERSIONS_BY_DEFAULT`, `QUEUE_FAILED_DRIVER`
- `REDIS_BACKOFF_ALGORITHM`, `REDIS_BACKOFF_BASE`, `REDIS_BACKOFF_CAP`, `REDIS_CACHE_CONNECTION`, `REDIS_CACHE_LOCK_CONNECTION`, `REDIS_CLUSTER`, `REDIS_MAX_RETRIES`, `REDIS_PERSISTENT`
- `RESEND_API_KEY`
- `SANCTUM_TOKEN_PREFIX`
- `SESSION_CONNECTION`, `SESSION_EXPIRE_ON_CLOSE`, `SESSION_PARTITIONED_COOKIE`, `SESSION_STORE`, `SESSION_TABLE`
- `SLACK_BOT_USER_DEFAULT_CHANNEL`, `SLACK_BOT_USER_OAUTH_TOKEN`
- `SQS_PREFIX`, `SQS_QUEUE`, `SQS_SUFFIX`

## Key custody and backups

Generate APP_KEY once in the owner's secret manager as a Laravel base64-prefixed 32-byte key. Use independent random material for the guest HMAC and passkey secret. Preserve the guest key across releases. Keep APP_KEY and its historical versions in an access-controlled vault apart from the database, files and images. Treat bootstrap/cache/config.php as secret. Store property credentials and MyInvois signing material through the relevant protected settings. Leave unused integrations disabled and their keys absent.

The backup operator supplies PGHOST, PGPORT, PGUSER and PGDATABASE matching the intended database and a protected password file (PGPASSFILE if nonstandard). Follow [backup and recovery](restore.md). Store the **backup encryption key** in a separate KMS under recovery-custodian access. Record its version with the backup ID. The data volume and offsite copies must be encrypted by the storage system. The scripts create plaintext within the mounted destinations. Keep the matching keys.env on an independently encrypted vault mount. Never archive the checkout or key vault with the data. Test access to both vaults during restore drills.

`scripts/backup.sh` is for copies taken during a release, when writes are paused. It does not run on a schedule. Before real guests, also turn on daily scheduled PostgreSQL backups in Coolify, sent to the encrypted off-site storage, and back up the private storage volume on the same schedule. A `pg_dump` is consistent on its own, so the database copy does not need a write pause. Restore one of these copies in a drill before go-live.

## Routine release

1. Freeze main at the reviewed green SHA. Record current SHA, image digest, migration status and environment version. Confirm a clean checkout, space, registry access and current backups. Keep an external copy of the previous scripts. Use the Coolify terminal in the running web container for all following commands.
2. Block new ingress with a temporary 503 at the proxy. Drain requests and stop the scheduler and Horizon with `supervisorctl -c /etc/roommah-supervisor.conf stop scheduler horizon` as root. Stop the fallback worker if active. Wait for jobs and transactions to finish. Pause any external cron. Take a consistent [backup](restore.md) while writes are stopped. Keep the traffic block through verification.
3. Enter a deploy shell with `su - deploy`, then run the following. Check the exported names against the intended vault configuration and verify the physical database host. Leave DB_URL unset.

```bash
cd /srv/roommah
export APP_ENV=production DB_DATABASE=roommah_prod
scripts/deploy.sh
```

The script records HEAD in .git/roommah-previous, enters file maintenance, pulls main fast-forward only, installs locked production PHP dependencies, clears stale caches, installs Node build dependencies and builds assets. It runs forced migrations, syncs permissions, caches config, routes, views and events, requests Horizon termination and a queue restart, then reopens Laravel. No active Horizon process is expected after the drain. Compare the printed commit with the approved SHA. A failure after entering maintenance leaves it active. Keep ingress blocked and inspect the first error. Never run up as a workaround. A leftover .git/roommah-release.lock directory may be removed with rmdir only after checking no release is running.

4. Exit the deploy shell. As root run `supervisorctl -c /etc/roommah-supervisor.conf start horizon scheduler`. Reload FPM with `supervisorctl -c /etc/roommah-supervisor.conf restart php-fpm`. Check status and verify through restricted ingress before lifting the block.

Horizon owns default and door-locks. The 660-second timeout is below Redis retry_after of 720 seconds. For temporary fallback stop horizon, then start queue with the same supervisorctl configuration. Stop queue before restarting horizon. Run one scheduler only. On a native installation disable scheduler autostart and stop it before installing [roommah.cron](../scripts/server/roommah.cron) as root-owned /etc/cron.d/roommah mode 0644. Verify PHP path, log rotation and cron service. Do not add cron to the Compose service.

## Recovery

Block ingress and drain all writers as above. Preserve the failed state, current transactions and payment references. Compare `git diff --name-status "$(cat .git/roommah-previous)" HEAD -- database/migrations` with `php artisan migrate:status` and the actual schema. Check for partially applied changes. Use the deploy shell and same environment exports.

- For unchanged migrations run `scripts/rollback.sh`. It rebuilds the recorded commit in detached HEAD, refreshes caches and workers and exits maintenance. The next deploy switches back to main. The marker holds one release only. A first install at the same SHA has no earlier code to recover.
- For a reviewed compatible addition or migration that never ran, use `scripts/rollback.sh --schema-compatible`. The release hardening migration `2026_12_15_015811_add_readiness_indexes_to_reservation_units_table.php` only adds arrival and departure indexes. Leave them in place. If removal is necessary and this is the latest migration, inspect `php artisan migrate:rollback --step=1 --pretend` on the newer checkout. Only if it drops exactly those two indexes may the owner run the same command without --pretend.
- Treat every other migration as restore-required until reviewed. Never reverse initial tables, column removals, financial data, backfills or destructive transformations on populated data. Prefer a forward fix when writes have resumed. For an incompatible release, get owner approval for the recovery point. Verify checksums, restore the matching dump into a new empty database with pg_restore using the [restore procedure](restore.md), and unpack storage.tar.gz into a fresh storage/app directory. The helper itself accepts only local test databases. Have the DBA recreate grants and extensions. Verify counts and decryption with matching vault keys. Preserve the original database and files. Switch the mount and environment to the restored pair, isolate stale Redis jobs and sessions, update the database export and clear cached config. Run `scripts/rollback.sh --restored`. Both flags are operator confirmations. Neither restores data.
- If Git metadata or dependencies cannot boot, use a clean clone of the recorded old SHA and its matching image, vault and storage. Rebuild dependencies and assets and cache the four Laravel resources there without pulling main or seeding again. Reconcile permissions, pending jobs, bookings and provider transactions since the recovery point before resuming. Repeat the worker and verification steps.

## Verify after deploy or rollback

1. Check `nginx -t`, `php-fpm -t` and `supervisorctl -c /etc/roommah-supervisor.conf status`. Expect nginx, php-fpm, horizon and scheduler running, queue stopped. Check /up over HTTPS for HTTP 200 and an ok value of true. A 503 blocks release. Inspect response headers, cookie flags and the asset manifest.
2. Run `php artisan horizon:status`, inspect the authorized /horizon dashboard and check failed jobs. Run `php artisan schedule:list` and verify a due task actually completes in the next scheduled interval. Check logs and alert delivery.
3. In an isolated property with outbound integrations disabled, make one synthetic unpaid test booking. Confirm availability falls by one, reload the reservation, cancel it and verify inventory returns with no payment. Verify a private document is inaccessible anonymously. Lift the traffic block only after these checks pass. Record SHA, backup ID, time and results without guest data.
