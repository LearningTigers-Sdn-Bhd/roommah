# Phase 01 slice 4: Feature flags

## Built

- Installed `laravel/pennant` (^1.28) and published `config/pennant.php` (default `database` store) and `database/migrations/2026_12_11_015422_create_features_table.php`.
- Added `tests/Feature/Platform/PennantSetupTest.php` verifying the `features` table and Pennant database store on PostgreSQL.
- Per owner decision, added no feature classes and no property scope yet (properties arrive in Phase 02).

## Ported from estatell

None. Fresh Laravel Pennant installation and published migration.

## Left out

- `FeatureServiceProvider`, `PlatformFeature` enum, feature classes, and property scope: properties do not exist until Phase 02 (owner decision).

## Fixed while porting

None.

## Behavior changes

None.

## Frontend contract

None. This slice adds no route and no page.

## Results

```text
$ composer ci:check
pass: All 114 files are correctly formatted
pass: Found no warnings or lint errors in 65 files
tsc --noEmit: passed
{"tool":"pint","result":"passed"}
{"tool":"phpstan","result":"passed","errors":0}
{"tool":"pest","result":"passed","tests":89,"passed":89,"assertions":473,"duration_ms":5354}

$ composer audit
No security vulnerability advisories found.
```

## Open

- Property-scoped feature classes and `FeatureServiceProvider` will be added once the `properties` table exists in Phase 02.
