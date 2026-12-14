# Phase 18 slice 1: TTLock connections and stay PINs

## Built

- Property-scoped TTLock connection and gateway inventory, room mapping, health snapshot, and staff retry. Pennant feature off by default; an enabled feature does not enable automation until staff enable the connection.
- Timed guest PINs for the actual occupied room. Reconciliation runs after front-desk commit on check-in, move, date changes, checkout, undo, cancellation and no-show. The scheduler covers future moves and expiration.
- Encrypted access and refresh tokens and encrypted PINs. Staff pages show status and actionable refusal text, not credentials. State transitions and settings writes have redacted activity records. Staff with `settings.manage` receive an alert on issuance or revocation failure.
- Tables: `door_lock_connections` (one per property); `door_locks` (one mapping per room, provider lock ID globally unique); `door_passcodes` (one unresolved credential per stay, unique durable operation key, composite property/stay and property/lock foreign keys).

## Ported from estatell

| estatell file                                                                                                                                 | Roommah file                                                                                                                                              | Change                                                                                             |
| --------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `app/Services/DoorLocks/TtlockApi.php`, `TtlockException.php`                                                                                 | `app/Integrations/Ttlock/`                                                                                                                                | Provider contract, bounded requests, token refresh, inventory, gateway PIN creation and removal.   |
| `app/Actions/DoorLocks/{SaveDoorLockConnection,SyncDoorLocks,LinkDoorLock}.php`                                                               | `app/Actions/DoorLocks/{ConnectDoorLocks,SyncDoorLocks,MapDoorLock}.php`                                                                                  | Separate connect, sync and mapping. Preserves prior mappings and forbids cross-property ownership. |
| `app/Actions/DoorLocks/{SyncStayPasscodes,IssueDoorPasscode,RevokeDoorPasscode}.php`, `app/Services/DoorLocks/{StayLocks,PasscodeWindow}.php` | `app/Actions/DoorLocks/{SyncStayPasscodes,WorkStayPasscode,RecordPasscodeState}.php`, `app/Services/DoorLocks/{OccupiedStayRoom,DesiredStayPasscode}.php` | Claim then call outside the transaction; reconcile against current stay after provider response.   |
| `app/Actions/FrontDesk/AutoAssignRooms.php`                                                                                                   | `app/Actions/FrontDesk/AutoAssignRooms.php`, `app/Services/FrontDesk/Contracts/RoomAssignmentPriority.php`                                                | Prefer eligible mapped rooms without a reverse dependency from FrontDesk.                          |

## Left out

Keyport, eLock, IC cards, remote unlock, staff-chosen PINs and keypad-wide Delete PINs. A generated offline PIN cannot be reliably revoked remotely, so automation requires a gateway. No provider call or guest delivery is part of staff check-in itself.

## Fixed while porting

| ID or new | Problem                                                             | Fix                                                                                                                           | Test                                     |
| --------- | ------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------- |
| New       | A timed-out provider write can have created a credential            | Persist a random PIN and stable operation label before calling TTLock; reconcile the exact pair before retrying.              | `StayPasscodesTest`                      |
| New       | Delay, room move, or changed stay could expose obsolete credentials | Re-read live occupied room/window under the stay lock. Remove the previous PIN before replacement and retain failed removals. | `StayPasscodesTest`                      |
| New       | Request or response details can contain credentials                 | Redacted local failure messages; encrypted secrets never enter staff props or activities.                                     | `TtlockGatewayTest`, `StayPasscodesTest` |

## Behavior changes

Only gateway-backed, available locks on an enabled property qualify for allocation priority and automatic PINs. For changed windows, the worker removes the old PIN before issuing a replacement. If removal fails, it does not issue a replacement until staff or a retry resolves the removal. Staff can arrange alternate room access while the provider is offline. Missing locks remain visible in inventory. Reconnection cannot silently switch an existing property to a different TTLock account.

## Frontend contract

Staff prefix: `/p/{property:code}/settings/door-locks`. All routes require active property membership, `settings.manage`, and enabled Door Locks feature. Foreign records return 404. Platform toggle additionally requires platform admin and 2FA.

| Method and URL | Route name                           | Page component                 | Props                                                                                                                                                           | Permission        |
| -------------- | ------------------------------------ | ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /`        | `property.settings.door-locks.index` | `property/settings/door-locks` | `StaffDoorLockSettingsData`: `connection`, `locks`, `rooms`, paginated `passcodes` (`StaffDoorPasscodeData`, query `passcodes_page`). No PIN or provider token. | `settings.manage` |

| Form route                                                                    | Fields and rules                                            | On success                            | On refusal                                                                           |
| ----------------------------------------------------------------------------- | ----------------------------------------------------------- | ------------------------------------- | ------------------------------------------------------------------------------------ |
| `POST /connect`                                                               | `username` ≤255 and `password` ≤1024, both required strings | Redirect with confirmation            | Validation or redacted provider refusal                                              |
| `POST /sync`, `POST /test`                                                    | No form data                                                | Import inventory and redirect         | Refusal if not connected or provider cannot list inventory                           |
| `PUT /enabled`                                                                | Required boolean `enabled`                                  | Redirect. Disabling schedules cleanup | Cannot enable with unresolved credentials after shutdown                             |
| `PUT /locks/{doorLock}/room`                                                  | `room_id` nullable, active room at this property            | Redirect                              | 404 for foreign records; refusal for occupied lock mapping or duplicate room mapping |
| `POST /p/{property}/reservations/{reservation}/units/{unit}/door-locks/retry` | Scoped reservation and unit, no form data                   | Redirect after dispatch               | 404 for unrelated or foreign stay                                                    |
| `POST /admin/properties/{property}/door-locks/feature`                        | Required boolean `enabled`                                  | Redirect to property admin details    | 403 without admin access and 2FA                                                     |

## Results

- Pint: passed.
- PHPStan: passed, 0 errors.
- DoorLocks, FrontDesk and architecture: 96 passed, 722 assertions, on `roommah_phase18_test` with `APP_ENV=testing`.
- Composer audit: no security vulnerability advisories.

## Open

- Run `php artisan queue:work door-locks --queue=door-locks --timeout=420` and Laravel scheduler. Keep workers and web on the same lock-capable cache. Dedicated connection retries after 480 seconds; tested overrides can use `TTLOCK_QUEUE_CONNECTION`.
- Configure `TTLOCK_BASE_URL`, `TTLOCK_CLIENT_ID`, `TTLOCK_CLIENT_SECRET` for staging. No live provider acceptance yet: verify region, exact label/PIN reconciliation after a lost response, gateway revocation, and lock clock/validity behavior on staged hardware.
- Shared files for integration: `bootstrap/providers.php`, `config/queue.php`, `routes/web.php`, `routes/console.php`, `app/Actions/FrontDesk/AutoAssignRooms.php`.
