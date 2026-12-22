# Packages

Order of choice: Laravel itself, then an official Laravel package, then a community package. The full rule is in [AGENTS.md](../AGENTS.md#packages). Release dates were checked on Packagist on 2026-12-11. None is abandoned.

Install a package in the phase that first needs it, not before. Run `composer audit` after every change.

## Approved

| Package                                          | Official | Phase     | Why                                                                | Latest seen               |
| ------------------------------------------------ | -------- | --------- | ------------------------------------------------------------------ | ------------------------- |
| `laravel/fortify`                                | Yes      | installed | Login, reset, two-factor, passkeys                                 | -                         |
| `inertiajs/inertia-laravel`, `laravel/wayfinder` | Yes      | installed | Pages and typed routes                                             | -                         |
| `laravel/pennant`                                | Yes      | 01        | Feature flags per property                                         | 1.28.0, 2026-11           |
| `laravel/horizon`                                | Yes      | 00        | Redis queue workers and monitoring                                 | 5.52.0, 2026-11           |
| `laravel/sanctum`                                | Yes      | 16        | API tokens                                                         | 4.5.0, 2026-11            |
| `laravel/ai`                                     | Yes      | 22        | AI assistant                                                       | 1.6.0, 2026-12            |
| `spatie/laravel-permission`                      | No       | 02        | Roles per property. Laravel has gates but no role storage          | 8.6.1, 2026-12            |
| `spatie/laravel-data`                            | No       | 01        | Typed props. API Resources do not generate TypeScript              | 4.23.1, 2026-10           |
| `spatie/laravel-typescript-transformer`          | No       | 01        | TypeScript types for the owner's frontend                          | 3.3.0, 2026-06            |
| `spatie/laravel-activitylog`                     | No       | 02        | Audit trail. No official package                                   | 5.1.7, 2026-12            |
| `spatie/laravel-medialibrary`                    | No       | 02        | Photos, documents, conversions                                     | 11.23.17, 2026-12         |
| `brick/money`, `brick/math`                      | No       | 04        | Exact money. PHP has no money type                                 | 0.15.2 and 1.0.0, 2026-09 |
| `redberry/mailbox-for-laravel` (dev only)        | No       | 03        | Local mailbox page for outgoing mail                               | 3.0.0, 2026-10            |
| `propaganistas/laravel-phone`                    | No       | 07        | Phone validation to E.164                                          | 6.1.1, 2026-12            |
| `barryvdh/laravel-dompdf`                        | No       | 09        | PDF with no headless browser on the server                         | 3.1.2, 2026-02            |
| `spatie/simple-excel`                            | No       | 14        | Streams CSV and Excel with low memory                              | 3.11.2, 2026-11           |
| `country-flag-icons` (npm)                       | No       | frontend  | Flag images. Windows has no flag emoji. No dependencies, MIT       | 1.6.20                    |
| `league/flysystem-aws-s3-v3`                     | No       | 24        | Laravel's own S3 driver needs it. Only when files move to R2 or S3 | -                         |

## In estatell, not needed here

| Package                        | Use instead                                                                                 |
| ------------------------------ | ------------------------------------------------------------------------------------------- |
| `spatie/laravel-ciphersweet`   | Laravel's `encrypted` cast, plus an HMAC-SHA256 column for exact search. Four models use it |
| `spatie/period`                | `CarbonImmutable` and a date comparison. Two files use it                                   |
| `spatie/laravel-query-builder` | `when()` and an allowlist of sorts. Eleven files use it                                     |
| `pestphp/pest-plugin-browser`  | Frontend testing belongs to the owner                                                       |

## Asking for a new package

Write in the handoff report: what it does, why Laravel and official packages are not enough, last release date, PHP and Laravel support, dependencies it adds, `composer audit` result. Then wait for the owner.
