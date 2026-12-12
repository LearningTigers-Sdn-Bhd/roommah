# Phase 07 slice 4: Privacy and anonymization

## Built

- Added `guests.anonymize` permission (granted only to Owner by default) and synced existing properties via migration `2026_12_11_070004_sync_guest_anonymize_permission`.
- Built `AnonymizeGuest` action: locks the guest row, refuses already-anonymized or merged guests, deletes notes, detaches tags (preserving shared `Tag` rows), deletes identity documents/HMACs and schedules private scan deletion via `IdentityScanStorage` (`DB::afterCommit()`), replaces `full_name` with `Archived User #<id>` and rebuilds `name_key`, clears all personal fields/flags/blacklist/consent, scrubs personal names and `name_key` on merged aliases pointing to the guest, scrubs `reason` from earlier activity entries on the guest and its merged aliases, and records a value-free `guest.anonymized` audit log.
- Built `AnonymizeGuestRequest` enforcing server-side confirmation (`confirmation` must strictly equal `Confirm` after trimming surrounding spaces), `GuestAnonymizeController`, route `POST /p/{property:code}/guests/{guest}/anonymize` (`guests.anonymize.store`), and wired `canAnonymize` into `GuestController`.

## Ported from estatell

| estatell file                                              | Roommah file                                               | Change                                                                                                                                                                                                                                                             |
| ---------------------------------------------------------- | ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `app/Actions/Guests/AnonymizeGuest.php`                    | `app/Actions/Guests/AnonymizeGuest.php`                    | Added merged-alias name/name_key scrubbing and alias activity-log reason scrubbing; used `IdentityScanStorage` for rollback-safe physical scan deletion; set `Activity::$property_id`; omitted not-yet-built `GuestInHouse`, `FolioBalance`, and `TriggerWebhook`. |
| `app/Http/Controllers/Guests/GuestAnonymizeController.php` | `app/Http/Controllers/Guests/GuestAnonymizeController.php` | Uses `AnonymizeGuestRequest` (server-side confirmation validation) and `Toast`.                                                                                                                                                                                    |
| —                                                          | `app/Http/Requests/Guests/AnonymizeGuestRequest.php`       | New Form Request enforcing case-sensitive `Confirm` (ignoring surrounding spaces) on the server.                                                                                                                                                                   |

## Left out

- `GuestInHouse`, `FolioBalance`, and `TriggerWebhook` calls (Reservations, Folio, and Webhooks arrive in later phases; no placeholder services created).
- `BulkUpdateGuests` / bulk archive endpoint (not part of this slice).

## Fixed while porting

| ID or new | Problem                                                                                                                                                                                                                             | Fix                                                                                                                                                                                   | Test                                                                                                                                                             |
| --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| New       | Estatell's single-guest archive route checked the `Confirm` word only in the browser                                                                                                                                                | Added `AnonymizeGuestRequest` validating `confirmation === 'Confirm'` (trimmed, case-sensitive) on the server                                                                         | `tests/Feature/Guests/GuestAnonymizeTest.php` (`destructive confirmation is validated strictly on the server`)                                                   |
| New       | Anonymizing a survivor guest left personal names on merged alias rows (`merged_into_id = $guest->id`) and left blacklist `reason` text in activity entries on those aliases, leaking personal data through redirects and audit logs | Scrubbed merged aliases' `full_name` to `Archived User #<aliasId>`, rebuilt their `name_key`, and scrubbed `reason` across activity entries for both the guest and all merged aliases | `tests/Feature/Guests/GuestAnonymizeTest.php` (`anonymizing clears personal data, files, lookup, activity reasons, and merged alias names while keeping record`) |
| New       | Deleting documents inside a transaction deleted scan files immediately before commit                                                                                                                                                | Used `IdentityScanStorage` to defer physical scan deletion to `DB::afterCommit()`                                                                                                     | `tests/Feature/Guests/GuestAnonymizeTest.php`                                                                                                                    |

## Behavior changes

- `POST /p/{property:code}/guests/{guest}/anonymize` now requires `confirmation` (`Confirm`, case-sensitive, surrounding spaces ignored) on the server; missing or mismatched confirmation returns `422`.
- Anonymizing a guest also rewrites merged aliases pointing to it to `Archived User #<aliasId>` and scrubs `reason` from their earlier activity entries.
- `guest.anonymized` activity properties include `aliases_scrubbed`.

## Integration obligations for later phases

When the following modules arrive, they must add their checks and preserve legal records:

1. **Reservations (Phase 08):** Add an in-house occupant refusal inside `AnonymizeGuest` (refuse if the guest is an occupant in `unit_guests` of a unit with status `CheckedIn`; a booker who is not staying is not considered in-house).
2. **Folio (Phase 10):** Add a nonzero folio-balance refusal inside `AnonymizeGuest` (refuse if the guest is payer on any folio with a nonzero balance).
3. **Folio / E-Invoice (Phases 10 & 21):** Preserve frozen issued financial document snapshots (invoices, receipts, e-invoices) when a guest is anonymized.

## Frontend contract

| Method and URL                          | Route name     | Page component | Props (Data class)            | Permission    |
| --------------------------------------- | -------------- | -------------- | ----------------------------- | ------------- |
| `GET /p/{property:code}/guests`         | `guests.index` | `guests/index` | Added `canAnonymize` (`bool`) | `guests.view` |
| `GET /p/{property:code}/guests/{guest}` | `guests.show`  | `guests/show`  | Added `canAnonymize` (`bool`) | `guests.view` |

| Form route                                                                                        | Fields and rules                                                                 | On success                                                | On refusal                                                                                                                                                      |
| ------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- | --------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `POST /p/{property:code}/guests/{guest}/anonymize` (`guests.anonymize.store`, `guests.anonymize`) | `confirmation` (required, string, exact case-sensitive `Confirm` after trimming) | Redirect back (fallback `guests.show`) with success toast | `422` validation error if confirmation does not match; error toast if already anonymized; `404` if merged or foreign property; `403` without `guests.anonymize` |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    774 passed (5528 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- In-house occupant refusal (Reservations) and nonzero folio-balance refusal (Folio) must be wired into `AnonymizeGuest` when those modules are built (tracked above).
