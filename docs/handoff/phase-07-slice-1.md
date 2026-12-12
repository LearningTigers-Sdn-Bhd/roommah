# Phase 07 slice 1: Profiles, notes, tags and search

## Built

- Installed approved package `propaganistas/laravel-phone` (`6.1.1`) for phone validation and E.164 normalization.
- Added `guests`, `guest_notes`, `tags`, and `guest_tag` tables with PostgreSQL CHECK constraints (`guests_blacklist_check`, `guests_not_merged_into_self_check`, `guests_gender_check`, `guests_preferred_locale_check`, `guests_country_codes_check`), case-insensitive unique tag index per property (`tags_property_name_unique`), and synced `guests.view`, `guests.manage`, and `guests.blacklist` permissions to existing properties via `SyncPermissions`.
- Built `Guest`, `GuestNote`, `Tag` models, `Gender` enum, `GuestName` normalization service, `CountryOptions` intl country service, and `GuestDirectory` server-paginated directory (25 rows/page, search, status/tag/contact filters, allowlisted sorts).
- Built `CreateGuest`, `UpdateGuest`, `SetVip`, `BlacklistGuest`, `UnblacklistGuest`, `AddGuestNote`, and `SyncGuestTags` actions with row locks (`lockForUpdate()`) and value-free activity logging.
- Built `GuestController`, `GuestStatusController`, `GuestNoteController`, `EnsureGuestIsNotMerged` middleware, Form Requests (`GuestRequest`, `GuestProfileRules`, `BlacklistGuestRequest`, `GuestNoteRequest`), Data classes (`GuestData`, `GuestRowData`, `GuestNoteData`, `TagData`), and `routes/staff/guests.php`.

## Ported from estatell

| estatell file | Roommah file | Change |
| ------------- | ------------ | ------ |
| `database/migrations/2026_10_01_073859_create_guests_tables.php`, `2026_10_01_082823_add_name_key_to_guests_table.php` | `database/migrations/2026_12_11_070001_create_guests_tables.php` | Single clean create migration with `name_key`, `preferred_locale` CHECK, property-scoped indexes, and `SyncPermissions` call. Omitted e-invoice columns (`tin`, `state_code`). |
| `app/Enums/Gender.php` | `app/Enums/Guests/Gender.php` | Grouped under `Guests`, added `#[TypeScript]`. |
| `app/Models/Guest.php`, `GuestNote.php`, `Tag.php` | `app/Models/Guests/Guest.php`, `GuestNote.php`, `Tag.php` | Grouped under `Guests`, `final`, strict types, `SearchPattern::contains()` in `scopeMatchingText()`. |
| `app/Services/Guests/GuestName.php` | `app/Services/Guests/GuestName.php` | Ported normalization rules; capped fallback length at 150 chars. |
| `app/Services/Guests/CountryOptions.php` | `app/Services/Guests/CountryOptions.php` | Removed `app()` calls in favor of optional `Translator` injection; omitted unused `alpha2`/`alpha3` helpers. |
| `app/Services/Guests/GuestDirectory.php` | `app/Services/Guests/GuestDirectory.php` | Replaced `spatie/laravel-query-builder` with `when()` and allowlisted sorts; omitted stay-history and report-layout dependencies; guarded malformed filter values. |
| `app/Actions/Guests/CreateGuest.php`, `UpdateGuest.php`, `SetVip.php`, `BlacklistGuest.php`, `UnblacklistGuest.php`, `AddGuestNote.php`, `SyncGuestTags.php` | `app/Actions/Guests/*.php` | Removed `TriggerWebhook` calls; added `property_id` on `Activity`; wrapped `AddGuestNote` in transaction + `lockForUpdate()`; deduplicated tag names and handled unique-index races in `SyncGuestTags`. |
| `app/Http/Middleware/EnsureGuestIsNotMerged.php` | `app/Http/Middleware/EnsureGuestIsNotMerged.php` | Uses `Toast::info()`. |
| `app/Http/Controllers/Guests/GuestController.php`, `GuestNoteController.php` | `app/Http/Controllers/Guests/GuestController.php`, `GuestStatusController.php`, `GuestNoteController.php` | Split VIP/blacklist into `GuestStatusController` to stay thin and under method limits; removed `app()` calls. |
| `app/Http/Requests/Guests/GuestProfileRules.php`, `GuestRequest.php`, `BlacklistGuestRequest.php`, `GuestNoteRequest.php` | `app/Http/Requests/Guests/*.php` | Added `Input::optionalText()` scrubbing and `bail` rules so array inputs return 422 instead of 500; omitted `tin` and identity-document fields (deferred to slice 2). |
| `app/Data/Guests/GuestData.php`, `GuestRowData.php`, `GuestNoteData.php`, `TagData.php` | `app/Data/Guests/*.php` | Added `#[TypeScript]`, omitted stay figures and identity photo URL until later slices/phases. |
| `routes/guests.php` | `routes/staff/guests.php` | Scoped to slice 1 routes under `/p/{property:code}/guests`. |

## Left out

- `tin` and `state_code` columns and `SetGuestTaxDetails` (e-invoice integration belongs to a later phase).
- `GuestStayHistory`, `guests.stays.index`, stay columns/filters, `UnitNationality`, and `ReportKey::Guests` layout (reservations, folios, and reports belong to later phases).
- `guests.search` guest picker endpoint and `guests.bulk.*` endpoints (not part of slice 1; bulk actions wait for later).
- `TriggerWebhook` calls (webhook delivery belongs to a later phase).
- Identity document fields in `GuestRequest` and `CreateGuest`/`UpdateGuest` (delivered in slice 2).

## Fixed while porting

| ID or new | Problem | Fix | Test |
| --------- | ------- | --- | ---- |
| SEC-15 | `scopeMatchingText()` used raw `whereLike` without escaping `%` and `_` | Escaped search terms with `SearchPattern::contains()` and `ilike` | `tests/Feature/Guests/GuestTest.php` (`directory searches, filters, sorts, escapes wildcards, and paginates at 25 per page`) |
| New | `AddGuestNote` did not lock the guest row, risking a race with anonymization/merge | Wrapped `AddGuestNote` in `DB::transaction()` with `lockForUpdate()` | Covered in `GuestTest.php` and concurrency tests in slice 4 |
| New | `UnblacklistGuest` did not check `merged_into_id` / `anonymized_at` | Added closed-profile guard inside `lockForUpdate()` | `tests/Feature/Guests/GuestTest.php` |
| New | Passing arrays for `phone`/`full_name` or oversized `filter[tag]` could trigger TypeError / bigint overflow | Added `bail` + `Input::optionalText()` in requests and regex guard on `filter[tag]` + `'guest'` route pattern `[0-9]{1,18}` | `tests/Feature/Guests/GuestTest.php` |

## Behavior changes

- `guests.index` omits stay-history columns/filters and report column layout props until reservations/reports phases exist.
- `guests.update` and `guests.store` do not accept `tin` (deferred to e-invoice phase).

## Frontend contract

| Method and URL | Route name | Page component | Props (Data class) | Permission |
| -------------- | ---------- | -------------- | ------------------ | ---------- |
| `GET /p/{property:code}/guests` | `guests.index` | `guests/index` | `guests` (`PaginatedDataCollection<GuestRowData>`), `filters` (`{search, status, tag, contact}`), `sort`, `statuses`, `tags` (`TagData[]`), `contactOptions`, `countries`, `canManage`, `canBlacklist` | `guests.view` |
| `GET /p/{property:code}/guests/{guest}` | `guests.show` | `guests/show` | `guest` (`GuestData`), `tab: 'details'`, `canManage`, `canBlacklist`, `formOptions` (`{countries, genders, locales, tags}` or `null`) | `guests.view` |
| `GET /p/{property:code}/guests/{guest}/notes` | `guests.notes.index` | `guests/show` | `guest` (`GuestData`), `tab: 'notes'`, `canManage`, `canBlacklist`, `notes` (`GuestNoteData[]`) | `guests.view` |

| Form route | Fields and rules | On success | On refusal |
| ---------- | ---------------- | ---------- | ---------- |
| `POST /p/{property:code}/guests` (`guests.store`, `guests.manage`) | `full_name` (required, string, max 150), `email` (nullable, email:rfc, max 255), `phone` (nullable, string, max 30, valid phone for property country or international), `nationality_code` / `country_code` (nullable, ISO alpha-2), `date_of_birth` (nullable, Y-m-d, <= today), `gender` (`male`\|`female`), `preferred_locale` (`en`\|`ms`), `address_line1`/`address_line2` (max 150), `city`/`state` (max 100), `postal_code` (max 20), `tags` (nullable array max 20 of strings max 50) | Redirect to `guests.show` with success toast | 422 validation errors |
| `PUT /p/{property:code}/guests/{guest}` (`guests.update`, `guests.manage`) | Same as `guests.store` | Redirect to `guests.show` with success toast | 422 validation errors; error toast if anonymized; 404 if merged or foreign property |
| `POST /p/{property:code}/guests/{guest}/vip` (`guests.vip.store`, `guests.manage`) | None | Redirect back (fallback `guests.show`) with success toast | Error toast if already VIP or anonymized; 404 if merged |
| `DELETE /p/{property:code}/guests/{guest}/vip` (`guests.vip.destroy`, `guests.manage`) | None | Redirect back (fallback `guests.show`) with success toast | Error toast if not VIP or anonymized; 404 if merged |
| `POST /p/{property:code}/guests/{guest}/blacklist` (`guests.blacklist.store`, `guests.blacklist`) | `reason` (required, string, max 500) | Redirect back (fallback `guests.show`) with success toast | 422 validation error; error toast if already blacklisted or anonymized; 404 if merged |
| `DELETE /p/{property:code}/guests/{guest}/blacklist` (`guests.blacklist.destroy`, `guests.blacklist`) | None | Redirect back (fallback `guests.show`) with success toast | Error toast if not blacklisted or anonymized; 404 if merged |
| `POST /p/{property:code}/guests/{guest}/notes` (`guests.notes.store`, `guests.manage`) | `body` (required, string, max 2000) | Redirect to `guests.notes.index` with success toast | 422 validation error; error toast if anonymized; 404 if merged |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    740 passed (5040 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice. Identity documents, duplicate matching/merging, and anonymization follow in subsequent slices.
