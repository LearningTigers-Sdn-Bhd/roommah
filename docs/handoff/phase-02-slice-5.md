# Phase 02 slice 5: Business dates and numbering

## Built

- Added `business_dates` (with unique `(property_id, date)`, status CHECK, and partial unique index `business_dates_one_current_per_property` enforcing at most one `open` or `auditing` date per property), `document_sequences` (unique `(property_id, type, year)`, type CHECK), `properties.document_prefix` (unique, CHECK `^[A-Z0-9]{3,10}$`), and `property_document_prefix_histories`.
- Added `BusinessDateStatus` (`Open`, `Auditing`, `Closed` with `canTransitionTo()`), `DocumentType` (`Reservation`, `RegistrationCard`, `Folio`, `Receipt`, `Invoice`, `CreditNote` with type codes `1, 2, 3, 5, 7, 8`), `BusinessDate`, `DocumentSequence`, `PropertyDocumentPrefixHistory` models, `BusinessDateFactory`, and morph map aliases (`business_date`, `document_sequence`).
- Placed `PropertyToday` and `GenerateDocumentPrefix` in `BusinessDates` so `BusinessDates` depends on `Property` in one direction only (`BusinessDates -> Property`).
- Added `CurrentBusinessDate`, `FirstBusinessDate`, `DocumentReference`, `IssuedDocumentNumber`, `NextDocumentNumber` (without `planned`, `ceiling`, or `floor`), `OpenBusinessDate`, `MakePropertyLive`, and discovered listener `GeneratePropertyDocumentPrefix` on `PropertyCreated`.
- Added `POST /admin/properties/{property}/go-live` (`admin.properties.go-live`, `admin.2fa`) so admins can transition an Onboarding property to Live and open its first business date (today in the property's time zone). Phase 20 replaces this with approval.
- Added `GET /p/{property:code}/business-date` (`property.business-date.show`) returning JSON `BusinessDateData|null`.

## Ported from estatell

| estatell file                                     | Roommah file                                           | Change                                                                                               |
| ------------------------------------------------- | ------------------------------------------------------ | ---------------------------------------------------------------------------------------------------- |
| `app/Services/Property/PropertyToday.php`         | `app/Services/BusinessDates/PropertyToday.php`         | Moved to `BusinessDates` to keep module direction one-way.                                           |
| `app/Actions/Property/GenerateDocumentPrefix.php` | `app/Actions/BusinessDates/GenerateDocumentPrefix.php` | Moved to `BusinessDates`; changed fallback prefix from `EST` to `RMH`; added row lock on property.   |
| `app/Services/NightAudit/CurrentBusinessDate.php` | `app/Services/BusinessDates/CurrentBusinessDate.php`   | Moved to `BusinessDates` (level 2).                                                                  |
| `app/Services/NightAudit/FirstBusinessDate.php`   | `app/Services/BusinessDates/FirstBusinessDate.php`     | Moved to `BusinessDates` (level 2).                                                                  |
| `app/Services/NightAudit/NextDocumentNumber.php`  | `app/Services/BusinessDates/NextDocumentNumber.php`    | Moved to `BusinessDates`; removed `planned`, `ceiling`, and `floor` (wastays replay importer logic). |

## Left out

- `PlannedDocumentNumbers`, `PlannedNumberRefused`, and `planned`/`ceiling`/`floor` arguments on `NextDocumentNumber` — wastays migration logic, cut per porting rules.
- Go-live approval workflow (`PendingApproval`) — arrives in phase 20.
- Night audit closing (`CloseAndOpenNext`) — arrives with NightAudit module.

## Fixed while porting

| ID or new | Problem                                                                                                                                  | Fix                                                                             | Test                                                            |
| --------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- | --------------------------------------------------------------- |
| New       | `GenerateDocumentPrefix` fell back to `EST` (estatell brand) and did not lock the property row before checking/writing `document_prefix` | Replaced fallback with `RMH` and added `lockForUpdate()` inside the transaction | `tests/Feature/BusinessDates/BusinessDatesAndNumberingTest.php` |

## Behavior changes

- Document prefix fallback for names without ASCII letters is `RMH` instead of `EST`.
- Admins transition Onboarding properties directly to Live via `POST /admin/properties/{property}/go-live`, opening today's date in the property's time zone (until phase 20 adds approval).
- `NextDocumentNumber` accepts only `(Property, DocumentType)` without `floor`, `planned`, or `ceiling`.

## Frontend contract

| Method and URL                | Route name                    | Page component  | Props (Data class)                                         | Permission                |
| ----------------------------- | ----------------------------- | --------------- | ---------------------------------------------------------- | ------------------------- |
| `GET /p/{code}/business-date` | `property.business-date.show` | (JSON endpoint) | `BusinessDateData\|null` (`date`, `status`, `system_date`) | `auth`, `property.access` |

| Form route                                                               | Fields and rules | On success                                          | On refusal                                                             |
| ------------------------------------------------------------------------ | ---------------- | --------------------------------------------------- | ---------------------------------------------------------------------- |
| `POST /admin/properties/{property}/go-live` (`admin.properties.go-live`) | none             | Redirect `admin.properties.show` with success toast | 422 (`property_cannot_go_live`, `property_has_no_owner`) / `admin.2fa` |

## Results

```text
npm run check:fix -> pass: Formatting completed for checked files; 0 warnings/errors in 65 files
npm run check -> pass: All 119 files are correctly formatted; 0 warnings/errors
npm run types:check -> pass (tsc --noEmit)
pint -> passed
phpstan -> passed (0 errors)
pest -> passed (138 tests, 138 passed, 905 assertions)
composer audit -> No security vulnerability advisories found.
cut-list grep -> (no matches)
```

## Open

- True simultaneous concurrency for `NextDocumentNumber` (two OS-level HTTP requests racing at the exact same millisecond) is enforced in PostgreSQL by `INSERT ... ON CONFLICT DO NOTHING` (`insertOrIgnore`) followed by `SELECT ... FOR UPDATE` (`lockForUpdate()`) inside `DB::transaction()`. Pest tests verify sequential ordering, year/type/property isolation, and sequence rollback when a caller transaction rolls back.
