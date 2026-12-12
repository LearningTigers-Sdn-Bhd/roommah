# Phase 07 slice 3: Duplicate suggestions and confirmed merge

## Built

- Added `guests.merge` permission (granted to Owner and Manager by default) and synced existing properties via migration `2026_12_11_070003_sync_guest_merge_permission`.
- Built `GuestMatchReason` enum (`phone`, `email`, `id_number`, `name_and_birth_date`, `name`), `GuestMatcher` service (property-scoped exact phone/email/HMAC ID/name+DOB/name matching, strong-before-weak ranking, 10-result cap, document-permission gate), `GuestMatchData`, `GuestProfileData`, `GuestMatchRequest`, and `GuestMatchController` (`POST /p/{property:code}/guests/matches`).
- Built `MergeGuests` action (transactional stable-ID `lockForUpdate()`, survivor precedence, VIP/blacklist/consent carry-over, moving notes/documents/tags, repointing earlier aliases directly to final survivor, value-free `guest.merged` audit log), `MergeGuestsRequest`, and `GuestMergeController` (`POST /p/{property:code}/guests/{guest}/merge`).
- Wired `duplicates` and `canMerge` props onto `GuestController::show()`.

## Guest reference inventory (Roommah)

All tables currently referencing `guests` in Roommah and how `MergeGuests` accounts for each:

| Table and column                          | Handling in `MergeGuests`                                                                                                                                                                                |
| ----------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `guests.merged_into_id`                   | Earlier rows pointing at the merged guest are repointed directly to the final survivor (`where('property_id', ...)->where('merged_into_id', $merged->id)->update(['merged_into_id' => $survivor->id])`). |
| `guest_notes.guest_id`                    | Updated to the survivor's `id`. Count recorded in `notes_moved`.                                                                                                                                         |
| `guest_identity_documents.guest_id`       | Updated to the survivor's `id` (retaining scans and `number_hmac`). Count recorded in `documents_moved`.                                                                                                 |
| `guest_tag.guest_id`                      | Unioned onto survivor via `syncWithoutDetaching()` and detached from merged guest. Added count recorded in `tags_added`.                                                                                 |
| `activity_log` (`subject_type = 'guest'`) | Historical entries stay on the merged guest row (which remains in `guests` with `merged_into_id` set).                                                                                                   |

Future modules (`reservations`, `unit_guests`, `folios`, `ai_contacts`) do not exist yet and will add their own repointing hooks when built.

## Ported from estatell

| estatell file                                                                      | Roommah file                            | Change                                                                                                                                                                                                |
| ---------------------------------------------------------------------------------- | --------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Enums/GuestMatchReason.php`                                                   | `app/Enums/Guests/GuestMatchReason.php` | Grouped under `Guests`, added `#[TypeScript]`.                                                                                                                                                        |
| `app/Services/Guests/GuestMatcher.php`                                             | `app/Services/Guests/GuestMatcher.php`  | Replaced CipherSweet blind index loop with single property-scoped `whereIn('number_hmac', ...)` query; added deterministic ID tie-breaker; short-circuited `forGuest()` for merged/anonymized guests. |
| `app/Actions/Guests/MergeGuests.php`                                               | `app/Actions/Guests/MergeGuests.php`    | Omitted not-yet-built `RepointGuestReservations`, `RepointGuestFolios`, `RepointGuestAiContacts`, and `TriggerWebhook`; set `Activity::$property_id`.                                                 |
| `app/Data/Guests/GuestMatchData.php`, `GuestProfileData.php`                       | `app/Data/Guests/*.php`                 | Added `#[TypeScript]`, `final`.                                                                                                                                                                       |
| `app/Http/Requests/Guests/GuestMatchRequest.php`, `MergeGuestsRequest.php`         | `app/Http/Requests/Guests/*.php`        | Added `Input::optionalText()`, `bail`, and integer bounds (`1..999999999999999999`) to prevent bigint overflow; added `id_numbers` to `$exceptions->dontFlash(...)`.                                  |
| `app/Http/Controllers/Guests/GuestMatchController.php`, `GuestMergeController.php` | `app/Http/Controllers/Guests/*.php`     | Uses `Toast::success()` / `Toast::error()`.                                                                                                                                                           |

## Left out

- `RepointGuestReservations`, `RepointGuestFolios`, `RepointGuestAiContacts`, and `TriggerWebhook` (belong to later phases; no placeholder services created).

## Fixed while porting

| ID or new | Problem                                                                                                                         | Fix                                                                                  | Test                                                                                    |
| --------- | ------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------- |
| New       | `GuestMatcher::guestIdsWithNumbers()` queried once per ID number without a property filter on the documents table               | Batched into a single `where('property_id', ...)->whereIn('number_hmac', ...)` query | `tests/Feature/Guests/GuestMatchingTest.php`                                            |
| New       | `MergeGuestsRequest` and `GuestMatchRequest` did not bound integer IDs against PostgreSQL bigint overflow or scrub array inputs | Added `bail`, `Input::optionalText()`, and `min:1`, `max:999999999999999999`         | `tests/Feature/Guests/GuestMatchingTest.php`, `tests/Feature/Guests/GuestMergeTest.php` |
| New       | `id_numbers` could be flashed on validation failure                                                                             | Added `id_numbers` to `$exceptions->dontFlash(...)` in `bootstrap/app.php`           | `bootstrap/app.php`                                                                     |

## Behavior changes

- `guest.merged` activity properties omit reservation, folio, and AI contact counters until those modules exist.

## Frontend contract

| Method and URL                           | Route name       | Page component | Props (Data class)                                                                           | Permission    |
| ---------------------------------------- | ---------------- | -------------- | -------------------------------------------------------------------------------------------- | ------------- |
| `GET /p/{property:code}/guests/{guest}`  | `guests.show`    | `guests/show`  | Added `duplicates` (`GuestMatchData[]`) and `canMerge` (`bool`)                              | `guests.view` |
| `POST /p/{property:code}/guests/matches` | `guests.matches` | JSON           | `{ matches: GuestMatchData[] }` (max 10; ID matches omitted without `guests.view-documents`) | `guests.view` |

| Form route                                                                            | Fields and rules                                                                                                                                                                                                                    | On success                                              | On refusal                                                                                                                                           |
| ------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| `POST /p/{property:code}/guests/matches` (`guests.matches`, `guests.view`)            | `name` (nullable string max 150), `email` (nullable string max 255), `phone` (nullable string max 30), `date_of_birth` (nullable `Y-m-d`), `id_numbers` (nullable array max 5 of strings max 40), `exclude_guest_id` (nullable int) | `200 OK` JSON `{ matches }`                             | `422` validation errors; `403` without `guests.view`                                                                                                 |
| `POST /p/{property:code}/guests/{guest}/merge` (`guests.merge.store`, `guests.merge`) | `duplicate_id` (required int, exists in property's `guests`)                                                                                                                                                                        | Redirect to `guests.show` (survivor) with success toast | `422` validation error (foreign/missing/malformed); error toast if self-merge, already merged, or anonymized; `404` if survivor is merged or foreign |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    765 passed (5387 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- Later phases (Reservations, Folio, AI Assistant) must register their guest repointing hooks inside `MergeGuests`.
