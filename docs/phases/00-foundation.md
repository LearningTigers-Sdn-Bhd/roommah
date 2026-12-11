# Phase 00: Foundation

A clean, strict base that every later phase builds on. No business features.

## Read

- `AGENTS.md`, all of `docs/architecture.md`
- estatell `bootstrap/app.php`, `tests/TestCase.php`, `.github/workflows/tests.yml` for reference

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice         | Build                                                                                                                                                                                                                                                                                                                                                     |
| --- | ------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Runtime       | PostgreSQL and Redis in `.env.example`, `.env` and `phpunit.xml` (databases `dev_db_roommah`, `dev_db_roommah_test`; array cache and sync queue in tests). `composer.json` requires PHP `^8.5`, `ext-pdo_pgsql`, `ext-redis`. Remove `database/database.sqlite`. CI gets PostgreSQL and Redis services. Horizon installed and limited to platform admins. |
| 2   | Strictness    | `Model::shouldBeStrict()` outside production, `Relation::enforceMorphMap()`, immutable dates, encrypted session and secure cookie outside local. PHPStan stays at level 7 or higher. Freeze the clock in `tests/TestCase.php`. `inertia.testing.ensure_pages_exist` is false. `withoutVite()` in tests.                                                   |
| 3   | Guard tests   | `tests/Arch/`: module direction from `architecture.md`; no file in `app/` over 300 lines; strict types; no `env()` outside config; controllers do not use `DB`; Actions and Services do not call `app()`; models do not use Actions.                                                                                                                      |
| 4   | Shared kernel | `Support\SearchPattern` (escapes `%`, `_`, `\`), `Exceptions\ActionRefused`, the standard toast for refusals, exception rendering for web and `/api`. Focused providers. Delete the example tests and the `inspire` command if present.                                                                                                                   |

## Watch out

- The starter kit tests run on SQLite. Change them to PostgreSQL first, or later constraints will not be tested.
- Do not create empty folders for later modules.
- Guard tests must fail when broken. Prove it once with a temporary bad file, then remove it.

## Must be tested

- The existing starter kit tests pass on PostgreSQL
- Each guard test was seen failing on purpose

## Done when

`composer test` and CI are green on PostgreSQL. SEC-11, SEC-12 and SEC-13 are closed.
