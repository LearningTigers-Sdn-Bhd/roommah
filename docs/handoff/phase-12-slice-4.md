# Phase 12 slice 4: Guest requests and resolution metrics

## Built

- Added guest request permissions (`guest-requests.view`, `guest-requests.manage`, `guest-requests.resolve`) to `PermissionEnum` and mapped defaults on `DefaultRoleEnum` (`Owner`, `Manager`, `FrontDesk`, `Housekeeping`), synced for existing properties via `SyncPermissions`.
- Created migration `database/migrations/2026_12_13_120004_create_guest_requests_table.php` for `guest_requests`:
    - Property-scoped `property_id`, nullable `reservation_unit_id` and `room_id` (`restrictOnDelete`), `type` CHECK (`housekeeping`, `maintenance`, `complaint`, `other`), `source` CHECK (`in_person`, `phone`, `message`, `concierge`), `status` CHECK (`open`, `in_progress`, `resolved`, `cancelled`), `assigned_to`/`assigned_at`, `started_at`, `opened_at`/`opened_business_date`/`opened_by`, `resolved_at`/`resolved_business_date`/`resolved_by`, `cancelled_at`/`cancelled_by`, `resolution_note`, `external_reference`.
    - CHECK constraints: `reservation_unit_id IS NOT NULL OR room_id IS NOT NULL`, `(status = 'resolved') = (resolved_at IS NOT NULL)`, `(resolved_at IS NULL) = (resolved_business_date IS NULL)`, `(status = 'cancelled') = (cancelled_at IS NOT NULL)`.
    - Partial unique index `guest_requests_external_reference_unique` (`WHERE external_reference IS NOT NULL`) and operational indexes on `(property_id, status)`, `(property_id, type, resolved_business_date)`, `(reservation_unit_id)`, `(room_id)`, and `(assigned_to)`.
- Implemented enums (`GuestRequestStatus`, `GuestRequestType`, `GuestRequestSource`, `GuestRequestRefusal`), `GuestRequest` model + factory, after-commit events (`GuestRequestOpened`, `GuestRequestAssigned`, `GuestRequestResolved`), queued operational notification (`GuestRequestAssignedNotification`), discovered listener (`NotifyGuestRequestAssignee`), and `StayOperationsServiceProvider` morph map & property-scoped route binding.
- Implemented services: `GuestRequestDay` (`CurrentBusinessDate` with `PropertyToday` fallback), `GuestRequestMetrics` (PostgreSQL `percentile_cont(0.5)` median elapsed clock seconds grouped by `resolved_business_date`, excluding cancelled requests, reusable by Dashboard and Phase 14 Reports), and `GuestRequestListBuilder` (fixed O(1) queries, filters, counts, server-provided `available_actions`, privacy-hardened for Housekeeping users).
- Implemented Actions: `GuestRequestResult`, `OpenGuestRequest` (stay/room eligibility, in-house vs checked-out rules, room-stay matching, default room lookup), `AssignGuestRequest` (active property staff validation, post-commit notification), `StartGuestRequest`, `ResolveGuestRequest`, `CancelGuestRequest` (mandatory note), and `ReopenGuestRequest` (same-open-business-date reopen preserving first `opened_at`, closed-business-date refusal).
- Wired controllers (`GuestRequestController`, `GuestRequestMetricsController`), Form Requests, and `routes/staff/guest-requests.php` (including reservation-scoped request listing and metrics endpoint).

## Ported from estatell

| estatell file                                                                                                   | Roommah file                                                                                   | Change                                                                                                                                                  |
| --------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Enums/GuestRequest{Status,Type,Source,Refusal}.php`                                                        | `app/Enums/GuestRequests/*.php`                                                                | Strict types, `#[TypeScript]`; 4 source request types (`Housekeeping`, `Maintenance`, `Complaint`, `Other`)                                             |
| `app/Actions/GuestRequests/{Open,Assign,Start,Resolve,Cancel,Reopen}GuestRequest.php`, `GuestRequestResult.php` | `app/Actions/GuestRequests/*.php`                                                              | Added `assigned_at`, `started_at`, `cancelled_at`, `cancelled_by`; after-commit events (`ShouldDispatchAfterCommit`) so rolled-back writes never notify |
| `app/Services/GuestRequests/{GuestRequestDay,GuestRequestListBuilder}.php`                                      | `app/Services/GuestRequests/{GuestRequestDay,GuestRequestListBuilder,GuestRequestMetrics}.php` | Added reusable `GuestRequestMetrics` with PostgreSQL `percentile_cont(0.5)`; privacy-hardened list builder                                              |
| `app/Http/Controllers/GuestRequests/GuestRequestController.php`                                                 | `app/Http/Controllers/GuestRequests/{GuestRequest,GuestRequestMetrics}Controller.php`          | Split into 2 thin final controllers (`<= 7` methods each)                                                                                               |

## Left out

- External Concierge intake API (Phase 18) and full Reports module (Phase 14) — schema (`external_reference` partial unique index, `source = concierge`) and `GuestRequestMetrics` read service are ready for reuse.

## Fixed while porting

| ID or new | Problem                                                                                                                  | Fix                                                                                                              | Test                                                |
| --------- | ------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| New       | `timestampTz` columns with Eloquent's timezone-less formatting drifted by PostgreSQL session TZ (`+08:00`) vs app UTC    | Used standard UTC `timestamp` columns matching existing Roommah tables                                           | `tests/Feature/GuestRequests/GuestRequestsTest.php` |
| New       | Notifications fired inside transactions could leak on rollback                                                           | Dispatched `ShouldDispatchAfterCommit` events with discovered queued listener                                    | `tests/Feature/GuestRequests/GuestRequestsTest.php` |
| New       | `GuestRequestAssignedNotification` and list payloads must not leak guest contact/financial details to Housekeeping staff | Restricted notification and list payloads to operational fields only (no phone, email, ID, rates, or folio data) | `tests/Feature/GuestRequests/GuestRequestsTest.php` |

## Behavior changes

- Added explicit `assigned_at`, `started_at`, `cancelled_at`, and `cancelled_by` columns (with DB CHECK constraint for `cancelled_at`) so full lifecycle timestamps are queryable without parsing activity logs.

## Frontend contract

| Method and URL                                                     | Route name                          | Response / Props                                                                                    | Permission               |
| ------------------------------------------------------------------ | ----------------------------------- | --------------------------------------------------------------------------------------------------- | ------------------------ |
| `GET /p/{property:code}/guest-requests`                            | `guest-requests.index`              | Inertia `guest-requests/index`: `counts`, `requests`, `types`, `sources`, `canManage`, `canResolve` | `guest-requests.view`    |
| `GET /p/{property:code}/guest-requests/metrics`                    | `guest-requests.metrics`            | JSON `{ from, to, metrics: { complaint, housekeeping } }`                                           | `guest-requests.view`    |
| `GET /p/{property:code}/guest-requests/{guestRequest}`             | `guest-requests.show`               | JSON `{ request }`                                                                                  | `guest-requests.view`    |
| `POST /p/{property:code}/guest-requests`                           | `guest-requests.store`              | 201 JSON `{ request }` or 422 `{ error, code }`                                                     | `guest-requests.manage`  |
| `PUT /p/{property:code}/guest-requests/{guestRequest}/assign`      | `guest-requests.assign`             | JSON `{ request }`                                                                                  | `guest-requests.manage`  |
| `POST /p/{property:code}/guest-requests/{guestRequest}/start`      | `guest-requests.start`              | JSON `{ request }`                                                                                  | `guest-requests.resolve` |
| `POST /p/{property:code}/guest-requests/{guestRequest}/resolve`    | `guest-requests.resolve`            | JSON `{ request }`                                                                                  | `guest-requests.resolve` |
| `POST /p/{property:code}/guest-requests/{guestRequest}/cancel`     | `guest-requests.cancel`             | JSON `{ request }`                                                                                  | `guest-requests.manage`  |
| `POST /p/{property:code}/guest-requests/{guestRequest}/reopen`     | `guest-requests.reopen`             | JSON `{ request }`                                                                                  | `guest-requests.manage`  |
| `GET /p/{property:code}/reservations/{reservation}/guest-requests` | `reservations.guest-requests.index` | JSON `{ requests }`                                                                                 | `guest-requests.view`    |

## Audit corrections

- The dashboard adds a `guest_requests` To do item when active requests exist and the viewer has `guest-requests.view`. It returns `active_count`, `oldest_opened_at`, `action` and the active list URL.
- List and detail responses return null for `guest_name` without `guests.view`. Invalid metrics dates return field errors. Supply dates in YYYY-MM-DD format.
- Once business dates exist, closing the current date disables reopening resolved work even when the calendar date still matches. Resolution returns `no_open_date` until a current date is available.

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
{"tool":"pest","result":"passed","tests":954,"passed":954,"assertions":8559,"duration_ms":28786}

composer audit
No security vulnerability advisories found.

npm run check:fix
pass: Found no warnings or lint errors in 64 files
```

Query-count & privacy evidence:

- `GuestRequestsTest`: List query count is identical with 1 request vs 11 requests (fixed O(1)).
- `GuestRequestsTest`: Verified Housekeeping role receives no guest phone, email, or nightly rate data.

## Open

- Phase 12 implementation is complete across all four slices and ready for auditor review.
