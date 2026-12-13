# Phase 12 slice 1: Terms and registration card fields

## Built

- Added registration permissions (`registration-card.manage-terms`, `registration-card.sign`, `registration-card.send-link`, `registration-card.void`) to `PermissionEnum` and mapped defaults on `DefaultRoleEnum` (`Owner`, `Manager`, `FrontDesk`) with existing-property sync via `SyncPermissions`.
- Created migration `database/migrations/2026_12_13_120001_create_registration_terms_and_fields_tables.php`:
    - Added `registration_card_scope`, `card_required_for_check_in`, and `registration_card_header` + CHECK constraints to `property_settings`.
    - Created `terms_documents` with `kind` CHECK constraint, `(property_id, kind)` index, and partial unique index `terms_documents_one_default_per_kind` (`WHERE is_default`).
    - Created `registration_card_terms` with `locale` CHECK, `version >= 1` CHECK, unique `(terms_document_id, locale, version)`, and a PostgreSQL `BEFORE UPDATE` immutability trigger (`registration_card_terms_immutable_update`).
    - Created `registration_card_fields` with `field` CHECK (all 19 cases), `visibility` CHECK, unique `(property_id, field)`, and `(property_id, position)` index.
    - Added `room_types.terms_document_id` foreign key (`nullOnDelete()`).
    - Backfilled permissions, card fields, and default terms for existing properties.
- Shipped all 10 registration terms preset Markdown templates under `resources/terms/{standard_hotel,hostel,resort,serviced_apartment,homestay}/{en,ms}.md`.
- Implemented enums (`FieldVisibility`, `RegistrationCardField`, `RegistrationCardFieldGroup`, `RegistrationCardHeader`, `RegistrationCardScope`, `TermsDocumentKind`, `TermsPlaceholder`, `TermsPreset`), models & factories (`RegistrationCardFieldSetting`, `TermsDocument`, `RegistrationCardTerms`), and `StayOperationsServiceProvider` (morph map + property-scoped route binding & numeric ID patterns).
- Implemented services (`RegistrationCardFieldRules`, `RegistrationTermsResolver`, `ResolvedTerms`, `TermsRenderer`) and invokable Actions (`SeedRegistrationCardFields`, `SaveRegistrationCardFields`, `SeedRegistrationTerms`, `ApplyTermsPreset`, `CreateTermsDocument`, `DeleteTermsDocument`, `PublishRegistrationTerms`) plus `PropertyCreated` listener `SeedPropertyRegistrationDefaults`.
- Wired thin controllers (`RegistrationCardSettingsController`, `RegistrationTermsController`), Form Requests, Data classes, `routes/staff/registration.php`, and property-scoped `terms_document_id` validation on `RoomTypeRequest`.

## Ported from estatell

| estatell file                                                                                                                            | Roommah file                                                                                             | Change                                                                                                                 |
| ---------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| `app/Enums/FieldVisibility.php`, `RegistrationCardField*.php`, `Terms*.php`                                                              | `app/Enums/Registration/*.php`                                                                           | Grouped under `Registration` module with `#[TypeScript]` and strict types; all 19 `RegistrationCardField` cases ported |
| `app/Models/{RegistrationCardFieldSetting,TermsDocument,RegistrationCardTerms}.php`                                                      | `app/Models/Registration/*.php`                                                                          | Strict types, `final`, `RegistrationCardTerms` model + DB trigger enforce immutability                                 |
| `app/Actions/Registration/{Seed,Save}RegistrationCardFields.php`                                                                         | `app/Actions/Registration/{Seed,Save}RegistrationCardFields.php`                                         | Strict types, property-scoped activity log (`$activity->property_id`), cached tax check                                |
| `app/Actions/Registration/{SeedRegistrationTerms,ApplyTermsPreset,CreateTermsDocument,DeleteTermsDocument,PublishRegistrationTerms}.php` | `app/Actions/Registration/*.php`                                                                         | Row-locked version allocation, FK `23503` protection on delete, `property_id` on activity logs                         |
| `app/Services/Registration/{RegistrationCardFieldRules,RegistrationTermsResolver,ResolvedTerms,TermsRenderer}.php`                       | `app/Services/Registration/*.php`                                                                        | Uses Roommah string currency on `PropertySetting`, strict types, HTML-stripped Markdown (`SEC-16`)                     |
| `app/Http/Controllers/Registration/{RegistrationCardController,RegistrationTermsController,TermsDocumentController}.php`                 | `app/Http/Controllers/Registration/{RegistrationCardSettingsController,RegistrationTermsController}.php` | Consolidated to thin final controllers; fixed O(1) query count on layout & terms index                                 |
| `app/Http/Requests/Registration/*.php`                                                                                                   | `app/Http/Requests/Registration/*.php`                                                                   | Added `ApplyTermsPresetRequest`; method-injected `TermsRenderer`; safe scalar handling via `Input::text()`             |

## Left out

- Confirmation letter settings UI/routes (`ConfirmationLetterLettersController`, `room_types.letter_document_id`) — out of Phase 12 scope (only `TermsDocumentKind` kept for schema compatibility).
- `PrintLookData` logo preview prop on layout tab — deferred until print settings letterhead preview is wired by the frontend owner.
- None of the 19 `RegistrationCardField` cases were excluded; all 19 are applicable to Roommah.

## Fixed while porting

| ID or new | Problem                                                                                                                         | Fix                                                                                                                           | Test                                                          |
| --------- | ------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| New       | `CreateTermsDocumentRequest::prepareForValidation()` cast array input with `(string)`, risking 500 `Array to string conversion` | Used `Input::text()` and `is_string()` guards across Form Requests                                                            | `tests/Feature/Registration/RegistrationTermsTest.php`        |
| New       | `RegistrationCardFieldRules::nationalityIsNeededForTax()` ran per field on layout render (19 queries)                           | Computed `$nationalityNeeded` once per request and passed it to DTOs/rules                                                    | `tests/Feature/Registration/RegistrationCardSettingsTest.php` |
| New       | `RegistrationCardTerms` immutability relied solely on omitting update routes                                                    | Added both Eloquent `updating` guard (`LogicException`) and PostgreSQL `BEFORE UPDATE` trigger                                | `tests/Feature/Registration/RegistrationTermsTest.php`        |
| New       | `TermsDocument` route binding relied on `Property` relations                                                                    | Added explicit property-scoped `Route::bind('termsDocument', ...)` + `[0-9]{1,18}` pattern in `StayOperationsServiceProvider` | `tests/Feature/Registration/RegistrationTermsTest.php`        |

## Behavior changes

- None. All 19 card fields, visibility rules, contiguous group ordering, nationality foreign-tax lock, and 7-step terms resolution precedence match pinned estatell `352deaf75`.

## Frontend contract

| Method and URL                                                                      | Route name                                                 | Page component                          | Props (Data class)                                                                                                                            | Permission                       |
| ----------------------------------------------------------------------------------- | ---------------------------------------------------------- | --------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------- |
| `GET /p/{property:code}/settings/registration-card`                                 | `property.settings.registration-card.general`              | `settings/registration-card/edit`       | `settings` (`RegistrationCardSettingsData`), `propertyName`, `tab` (`general`), `canManageTerms`, `registrationCardScopes`                    | `settings.manage`                |
| `GET /p/{property:code}/settings/registration-card/layout`                          | `property.settings.registration-card.layout`               | `settings/registration-card/edit`       | `settings`, `propertyName`, `tab` (`layout`), `canManageTerms`, `header`, `headers`, `fields` (`RegistrationCardFieldData[]`)                 | `settings.manage`                |
| `GET /p/{property:code}/settings/registration-card/terms`                           | `property.settings.registration-card.terms`                | `settings/registration-card/edit`       | `settings`, `propertyName`, `tab` (`terms`), `canManageTerms`, `termsPresets`, `defaultTermsPreset`, `termsDocuments` (`TermsDocumentData[]`) | `registration-card.manage-terms` |
| `GET /p/{property:code}/settings/registration-card/terms/documents/{termsDocument}` | `property.settings.registration-card.terms.documents.edit` | `settings/registration-card/terms/edit` | `document` (`TermsDocumentData`), `editor` (`TermsEditorData`)                                                                                | `registration-card.manage-terms` |

| Form route                                                                                    | Fields and rules                                                                                                                                                                                  | On success                                     | On refusal                                                            |
| --------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------- | --------------------------------------------------------------------- |
| `PUT /p/{property:code}/settings/registration-card`                                           | `registration_card_scope` (`RegistrationCardScope`), `card_required_for_check_in` (`bool`), `id_document_retention_days` (`?int 1..3650`), `security_deposit_amount` (`decimal 0..9999999999.99`) | Redirect to `general` with success toast       | Validation errors                                                     |
| `PUT /p/{property:code}/settings/registration-card/layout`                                    | `fields` (all 19 keys with allowed `FieldVisibility`), `order` (all 19 distinct `RegistrationCardField` in contiguous group order), `header` (`RegistrationCardHeader`)                           | Redirect to `layout`                           | Validation errors or error toast without writing                      |
| `POST /p/{property:code}/settings/registration-card/terms/documents`                          | `name` (`string max:100`, unique per property/kind), `preset` (`TermsPreset`)                                                                                                                     | Redirect to document editor with success toast | Validation errors                                                     |
| `DELETE /p/{property:code}/settings/registration-card/terms/documents/{termsDocument}`        | None                                                                                                                                                                                              | Redirect to `terms` list with success toast    | Redirect to document editor with error toast if default or referenced |
| `POST /p/{property:code}/settings/registration-card/terms/documents/{termsDocument}/versions` | `locale` (`Locale`), `body` (`string max:30000`, valid placeholders, `<=10` checklist items)                                                                                                      | Redirect to document editor with success toast | Validation errors or error toast if unchanged                         |
| `POST /p/{property:code}/settings/registration-card/terms/documents/{termsDocument}/preset`   | `locale` (`Locale`), optional `preset` (`TermsPreset`)                                                                                                                                            | Redirect to document editor with success toast | Error toast if already matching template                              |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
{"tool":"pest","result":"passed","tests":937,"passed":937,"assertions":7222,"duration_ms":27614}

composer audit
No security vulnerability advisories found.

npm run check:fix
pass: Found no warnings or lint errors in 64 files
```

Query-count evidence:

- `RegistrationCardSettingsTest`: Layout tab query count is identical before and after adding 5 foreign-only taxes (fixed O(1)).
- `RegistrationTermsTest`: Terms index query count is identical with 1 document vs 8 documents (fixed O(1)).

## Open

- Slice 2 implements `registration_cards`, card signing (desk + secure guest link), PNG signature validation & private storage, frozen snapshots, PDF rendering, voiding, and real `RegistrationCardRequirement` integration in Front Desk check-in.
