# Phase 00 slice 3: Guard tests

## Built

- Added the `Arch` testsuite (`tests/Arch`) to `phpunit.xml`.
- Added `tests/Support/PhpFileInspector.php` using `PhpToken::tokenize()` to inspect PHP files without booting the framework.
- Added `tests/Arch/FileSizeTest.php` enforcing the 300-line limit on every PHP file in `app/`.
- Added `tests/Arch/ModuleDirectionTest.php` enforcing the module level hierarchy from `docs/architecture.md` (same level or lower only, no same-row mutual cycles, `app/Models/` exempt).
- Added `tests/Arch/CodeRulesTest.php` enforcing `declare(strict_types=1);` in `app/`, no `env()` outside `config/`, no `DB` in controllers, no `app()` or `resolve()` in Actions or Services, and no `App\Actions\*` references in Models.
- Added `declare(strict_types=1);` to the 15 starter-kit PHP files in `app/` so the strict-types guard applies with zero exceptions.
- Proved all 8 guard tests fail on purpose with temporary bad files (over-300-line file, missing strict types, `env()` in service, `DB` in controller, `app()` in action, Action in model, upward module import `Folio -> NightAudit`, and same-row cycle `Folio <-> Payments`), then removed all temporary files and folders.

## Ported from estatell

None. All guard tests are new for Roommah.

## Left out

- None.

## Fixed while porting

| ID or new | Problem                                                          | Fix                                                      | Test                           |
| --------- | ---------------------------------------------------------------- | -------------------------------------------------------- | ------------------------------ |
| new       | 15 starter-kit files in `app/` lacked `declare(strict_types=1);` | Added `declare(strict_types=1);` to every file in `app/` | `tests/Arch/CodeRulesTest.php` |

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
Tests: 54 passed (170 assertions)
Duration: 2.55s

$ composer audit
No security vulnerability advisories found.
```

## Open

- None.
