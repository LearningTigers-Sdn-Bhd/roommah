# Phase 00 slice 4: Shared kernel

## Built

- Added `App\Support\SearchPattern` (`escape`, `contains`, `startsWith`) to escape `\`, `%` and `_` for `LIKE` / `ILIKE` queries.
- Added `App\Support\Toast` (`success`, `error`, `info`, `warning`) flashing the standard `toast` payload (`['type' => ..., 'message' => ...]`) via `Inertia::flash()`.
- Added `App\Exceptions\ActionRefused` for expected Action refusals, marked `dontReport` in `bootstrap/app.php`.
- Added `App\Http\Responses\ApiError` for the standard `/api/*` JSON error envelope (`{"error": {"code": "...", "message": "..."}}`).
- Configured exception rendering in `bootstrap/app.php` for both web (Inertia `errors` page for 403/404/419/500/503, and refusal toast + redirect back for `ActionRefused`) and `/api/*` (standard JSON error envelope for `ActionRefused`, 401, 403, 404, 422, 429, HTTP errors, and 500 without leaking details).
- Split rate limiters out of `FortifyServiceProvider` into a focused `App\Providers\RateLimitingServiceProvider` and registered it in `bootstrap/providers.php`.
- Deleted starter-kit `tests/Feature/ExampleTest.php` and `tests/Unit/ExampleTest.php`, and removed the `inspire` command from `routes/console.php`.
- Added `tests/Unit/Support/SearchPatternTest.php` and `tests/Feature/ExceptionRenderingTest.php`.

## Ported from estatell

| estatell file                     | Roommah file                      | Change                                                                                                                                                                                                                                                          |
| --------------------------------- | --------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Http/Responses/ApiError.php` | `app/Http/Responses/ApiError.php` | Made `final` with `declare(strict_types=1)` and stricter header types                                                                                                                                                                                           |
| `bootstrap/app.php`               | `bootstrap/app.php`               | Kept clean web Inertia error rendering and `/api/*` JSON error rendering; added `ActionRefused`, 401 (`AuthenticationException`), 403 (`AccessDeniedHttpException`), and 404 (`NotFoundHttpException`) handling; left out POS, concierge, and module middleware |

## Left out

- estatell's POS terminal lock, concierge error page, and post-login stale intended URL redirect in `bootstrap/app.php` (no POS, concierge, or custom login response in Phase 00).
- `FeatureServiceProvider` (waits for Phase 01 when `laravel/pennant` is installed).

## Fixed while porting

| ID or new      | Problem                                                                                        | Fix                                                                                                                | Test                                       |
| -------------- | ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ | ------------------------------------------ |
| SEC-10 (early) | On `/api/*`, an authentication failure reaching the exception handler became a 500 in estatell | Added explicit `AuthenticationException` rendering on `/api/*` returning 401 with `error.code = 'unauthenticated'` | `tests/Feature/ExceptionRenderingTest.php` |
| new            | estatell's `/api/*` 500 message said "Something went wrong. Please see the front desk."        | Replaced with a neutral server error message without "something went wrong"                                        | `tests/Feature/ExceptionRenderingTest.php` |

## Behavior changes

None. No user-facing page or status moved.

## Frontend contract

None. This slice adds no route. When the frontend is built, Inertia error responses render the `errors` component with `{ status: number }`, and `ActionRefused` flashes `toast` with `{ type: 'error', message: string }`.

## Results

```text
$ vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

$ vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors (46/46)

$ php artisan test --compact
Tests: 59 passed (201 assertions)
Duration: 2.58s

$ composer audit
No security vulnerability advisories found.
```

## Open

- None.
