# Phase 00 slice 1: Runtime

## Built

- PostgreSQL everywhere. `dev_db_roommah` for development, `dev_db_roommah_test` for tests. The test database was created with `template0`.
- Redis for cache and queue after the switch. Horizon runs on the `redis` queue connection.
- `laravel/horizon` ^5.52 installed, config published, provider registered.
- Horizon gate outside local accepts only the emails in `HORIZON_ADMINS`. Local keeps Horizon's own local exception.
- `.env.example`, `.env` and `phpunit.xml` point at PostgreSQL and Redis. Tests keep array cache and sync queue.
- `composer.json` requires PHP `^8.5`, `ext-pdo_pgsql` and `ext-redis`.
- `database/database.sqlite` and its `.gitignore` removed.
- CI now starts PostgreSQL 18 and Redis 8, creates the test database, and runs `composer audit`.

## Ported from estatell

| estatell file                              | Roommah file                               | Change                                                                                                      |
| ------------------------------------------ | ------------------------------------------ | ----------------------------------------------------------------------------------------------------------- |
| `app/Providers/HorizonServiceProvider.php` | `app/Providers/HorizonServiceProvider.php` | Phase 00 has no permissions yet, so the gate reads the `HORIZON_ADMINS` allowlist instead of `can('admin')` |
| `config/horizon.php`                       | `config/horizon.php`                       | Added `admins`, and cast `APP_NAME` before `Str::slug` for PHPStan                                          |

## Left out

- estatell's Horizon notification routes. Nothing sends Horizon alerts yet.
- estatell's CI split into lint, types, frontend and tests jobs. Roommah keeps one job that runs the same checks.
- No `database/.gitignore`: there is no SQLite file left to ignore.

## Fixed while porting

| ID or new | Problem                                                                                                         | Fix                                   | Test                                  |
| --------- | --------------------------------------------------------------------------------------------------------------- | ------------------------------------- | ------------------------------------- |
| new       | Published Horizon config passed `env('APP_NAME')` straight to `Str::slug`, which PHPStan sees as `bool\|string` | Cast to string                        | PHPStan                               |
| new       | The published Horizon gate admitted nobody outside local                                                        | Gate reads `config('horizon.admins')` | `tests/Feature/HorizonAccessTest.php` |

## Behavior changes

None. No user-facing page or status moved.

## Frontend contract

None. This slice adds no route and no page.

## Results

```text
$ vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

$ vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}

$ php artisan test --compact
{"tool":"pest","result":"passed","tests":43,"passed":43,"assertions":150,"duration_ms":3002}

$ composer audit
No security vulnerability advisories found.
```

The 42 starter tests ran on PostgreSQL. `tests/Feature/HorizonAccessTest.php` is the one new test.

## Open

- CI was rewritten but not run on GitHub in this session. It needs one push to confirm the services and the test database step.
- Phase 01 replaces the `HORIZON_ADMINS` allowlist with platform admin accounts (D-013).
- Horizon needs a supervisor to show data. The owner runs the dev server, so `horizon:status` says inactive here; the routes and gate are registered.
