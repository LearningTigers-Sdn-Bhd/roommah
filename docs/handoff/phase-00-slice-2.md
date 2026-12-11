# Phase 00 slice 2: Strictness

## Built

- Enabled `Model::shouldBeStrict(! app()->isProduction())` and `Relation::enforceMorphMap([])` in `AppServiceProvider`, alongside immutable dates (`Date::use(CarbonImmutable::class)`).
- Set `config/session.php` defaults to `encrypt => env('SESSION_ENCRYPT', true)` and `secure => env('SESSION_SECURE_COOKIE', ! in_array(env('APP_ENV'), ['local', 'testing'], true))`, and updated `.env.example` and `.env`.
- Verified PHPStan remains at level 7 in `phpstan.neon`.
- Froze the test clock to `2026-10-14 12:00 UTC` and disabled Vite (`withoutVite()`) by default in `tests/TestCase.php`.
- Set `inertia.testing.ensure_pages_exist` to `false` in `config/inertia.php` so backend tests do not require frontend page files.
- Added `tests/Feature/RuntimeStrictnessTest.php` covering strict models, enforced morph map, immutable dates, frozen clock, Inertia testing config, and session encryption/secure-cookie defaults.

## Ported from estatell

| estatell file        | Roommah file         | Change                                                                                                                 |
| -------------------- | -------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| `tests/TestCase.php` | `tests/TestCase.php` | Added `declare(strict_types=1)` and ported `$fakesVite`, `withoutVite()` and the frozen clock (`2026-10-14 12:00 UTC`) |

## Left out

- None.

## Fixed while porting

| ID or new | Problem                                                                                     | Fix                                                                                                         | Test                                      |
| --------- | ------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- | ----------------------------------------- |
| SEC-11    | No `Model::shouldBeStrict()` and no `Relation::enforceMorphMap()`                           | Enabled both in `AppServiceProvider::configureDefaults()`                                                   | `tests/Feature/RuntimeStrictnessTest.php` |
| SEC-13    | Session data was not encrypted and secure cookies were not enabled by default outside local | Set `SESSION_ENCRYPT=true` by default and `SESSION_SECURE_COOKIE=true` by default outside `local`/`testing` | `tests/Feature/RuntimeStrictnessTest.php` |

## Behavior changes

None. No user-facing page or status moved.

## Frontend contract

None. This slice adds no route and no page.

## Results

```text
$ vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

$ vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors (41/41)

$ php artisan test --compact
Tests: 46 passed (162 assertions)
Duration: 2.47s

$ composer audit
No security vulnerability advisories found.
```

## Open

- None.
