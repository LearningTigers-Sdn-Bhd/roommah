# Phase 12 slice 2: Registration signing, links, PDF, and void

## Built

- Created migration `database/migrations/2026_12_13_120002_create_registration_cards_table.php` for `registration_cards`:
    - Property-scoped `property_id`, `unit_guest_id` (`restrictOnDelete`), `terms_id` (`restrictOnDelete`), `identity_document_id` (`nullOnDelete`), `status` CHECK (`draft`, `signed`, `void`), `signature_sha256`, `signing_token_hash` (unique), `signing_token_expires_at`, `signing_token_sent_at`, `void_reason`, `voided_at`, and `jsonb` frozen `snapshot`.
    - Partial unique index `registration_cards_one_open_per_unit_guest` (`WHERE status <> 'void'`) and `registration_cards_property_number_unique` (`WHERE number IS NOT NULL`).
- Implemented `RegistrationCardStatus` enum (`canTransitionTo()`), `RegistrationCard` model + factory (private `local` disk single-file media collections `signature` and `pdf`, hidden `signing_token_hash`), and `UnitGuest::registrationCards()`.
- Replaced `NullRegistrationCardRequirement` with real `PropertyRegistrationCardRequirement` bound in `FrontDeskServiceProvider` (enforcing `card_required_for_check_in`, `PrimaryOnly`, `EveryAdult` excluding known minors `<18` on arrival while requiring unknown-DOB guests, ignoring void cards, and rolling back check-in mutations on refusal).
- Implemented hardened `SignatureValidator` + `ValidatedSignature`: strict PNG data URL prefix, pre-decode encoded length check, strict base64 decoding, `1,000,000`-byte decoded ceiling, PNG magic bytes, pre-GD IHDR dimension/pixel bomb check (`<= 4000x4000`, `<= 8,000,000` pixels), `getimagesizefromstring()`, full GD `imagecreatefromstring()` verification, and SHA-256 integrity hash.
- Implemented `RegistrationCardStay`, `RegistrationCardSnapshot` (freezes guest, stay, room/room-type, prices, field layout, property header, terms document/version/locale/rendered HTML/parts, checklist ticks, consent evidence, and signature integrity hash), and `RegistrationCardPdf` + `resources/views/pdf/registration-card.blade.php` using `SafePdfFactory` (`SEC-16`) with stored signature SHA-256 verification before rendering.
- Implemented Actions: `PrepareRegistrationCard`, `SaveRegistrationCardDraft`, `SignRegistrationCard` (stale `expected_terms_id` check, checklist completeness, orphan media cleanup on failure), `StoreRegistrationCardPdf`, `VoidRegistrationCard`, and `IssueRegistrationCardSigningLink` (256-bit random token stored only as SHA-256 hash, 7-day expiry, invalidates superseded links, queues `RegistrationCardLinkNotification` when emailed).
- Wired staff routes in `routes/staff/registration.php`, public throttled (`throttle:guest-registration-card`) guest signing routes in `routes/guest.php`, and property-scoped route bindings in `StayOperationsServiceProvider`.
- Updated `DeleteTermsDocument` to explicitly refuse deleting any terms document referenced by a registration card.
- Formatted `docs/handoff/phase-12-slice-1.md` via `npm run check:fix` to resolve the CI markdown formatting check.

## Ported from estatell

| estatell file                                                                                                                   | Roommah file                                                                                                   | Change                                                                                                                              |
| ------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `app/Enums/RegistrationCardStatus.php`                                                                                          | `app/Enums/Registration/RegistrationCardStatus.php`                                                            | Strict types, `#[TypeScript]`                                                                                                       |
| `app/Models/RegistrationCard.php`                                                                                               | `app/Models/Registration/RegistrationCard.php`                                                                 | Private `local` disk media collections, `#[Hidden(['signing_token_hash'])]`, `signature_sha256`                                     |
| `app/Actions/Registration/{Prepare,SaveDraft,Sign,StorePdf,Void}RegistrationCard.php`                                           | `app/Actions/Registration/*.php`                                                                               | Hardened `SignatureValidator`, stale terms check, orphan media cleanup, `ActionRefused` exceptions, token invalidation on sign/void |
| `app/Services/Registration/{RegistrationCardRequirement,RegistrationCardSnapshot,RegistrationCardStay,RegistrationCardPdf}.php` | `app/Services/Registration/*.php`                                                                              | Implements `FrontDesk\Contracts\RegistrationCardRequirement`, uses `SafePdfFactory`, verifies `signature_sha256` before rendering   |
| `app/Http/Controllers/Registration/{GuestCard,RegistrationCardPdf}Controller.php`                                               | `app/Http/Controllers/Registration/{RegistrationCard,RegistrationCardPdf,GuestRegistrationCard}Controller.php` | Added full secure guest signing link endpoints (`routes/guest.php`)                                                                 |

## Left out

- Kiosk tablet pairing and full guest portal (explicitly excluded from Phase 12).

## Fixed while porting

| ID or new | Problem                                                                                                                                                                | Fix                                                                                                                                        | Test                                                         |
| --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------ |
| New       | estatell signature check only checked prefix, decoded length, and PNG magic bytes (vulnerable to pre-decode memory spikes, corrupt PNGs, and IHDR decompression bombs) | Built `SignatureValidator` checking encoded size pre-decode, IHDR width/height/pixels pre-GD, `getimagesizefromstring`, and full GD decode | `tests/Feature/Registration/RegistrationCardSigningTest.php` |
| New       | Stored signature PNG had no integrity verification on PDF regeneration                                                                                                 | Recorded `signature_sha256` on card and snapshot; verified `hash_equals` before embedding in PDF                                           | `tests/Feature/Registration/RegistrationCardSigningTest.php` |
| New       | Stale terms version could be signed silently if terms changed after preparation                                                                                        | Added `expected_terms_id` validation under lock (`stale_terms_version` refusal)                                                            | `tests/Feature/Registration/RegistrationCardSigningTest.php` |
| New       | Failed transaction after writing signature media could orphan files                                                                                                    | Caught `Throwable` and deleted newly written media on rollback                                                                             | `app/Actions/Registration/SignRegistrationCard.php`          |

## Behavior changes

- `SignRegistrationCard` throws `ActionRefused` with explicit error codes (`invalid_signature`, `card_not_draft`, `card_ineligible`, `terms_unavailable`, `stale_terms_version`, `incomplete_checklist`, `guest_closed`) instead of returning bare `false`.
- Public guest signing link routes are rate-limited (`20/min` per IP) and return 404 for invalid, expired, superseded, signed, or voided links to prevent guest enumeration.

## Frontend contract

| Method and URL                                                                                          | Route name                                  | Response / Props                                               | Permission                                  |
| ------------------------------------------------------------------------------------------------------- | ------------------------------------------- | -------------------------------------------------------------- | ------------------------------------------- |
| `GET /p/{property:code}/reservations/{reservation}/registration-cards`                                  | `reservations.registration-cards.index`     | JSON `{ cards: RegistrationCardData[] }`                       | `registration-card.sign`                    |
| `POST /p/{property:code}/reservations/{reservation}/unit-guests/{unitGuest}/registration-card/prepare`  | `reservations.registration-cards.prepare`   | JSON `{ card: RegistrationCardData }`                          | `registration-card.sign`                    |
| `GET /p/{property:code}/reservations/{reservation}/unit-guests/{unitGuest}/registration-card`           | `reservations.registration-cards.show`      | JSON `{ card, stay, terms }`                                   | `registration-card.sign`                    |
| `PUT /p/{property:code}/reservations/{reservation}/registration-cards/{registrationCard}/draft`         | `reservations.registration-cards.draft`     | JSON `{ card: RegistrationCardData }`                          | `registration-card.sign`                    |
| `POST /p/{property:code}/reservations/{reservation}/registration-cards/{registrationCard}/sign`         | `reservations.registration-cards.sign`      | JSON `{ card: RegistrationCardData }`                          | `registration-card.sign`                    |
| `POST /p/{property:code}/reservations/{reservation}/registration-cards/{registrationCard}/link`         | `reservations.registration-cards.link`      | JSON `{ url, expires_at, sent_by_email }`                      | `registration-card.send-link`               |
| `POST /p/{property:code}/reservations/{reservation}/registration-cards/{registrationCard}/void`         | `reservations.registration-cards.void`      | JSON `{ card: RegistrationCardData }`                          | `registration-card.void`                    |
| `GET /p/{property:code}/reservations/{reservation}/registration-cards/{registrationCard}/pdf`           | `reservations.registration-cards.pdf`       | Private `application/pdf` (`Cache-Control: private, no-store`) | `registration-card.sign`                    |
| `GET /p/{property:code}/reservations/{reservation}/unit-guests/{unitGuest}/registration-card/blank.pdf` | `reservations.registration-cards.blank-pdf` | Private `application/pdf`                                      | `registration-card.sign`                    |
| `GET /registration-cards/{token}`                                                                       | `guest.registration-cards.show`             | JSON `{ property_name, guest_full_name, fields, stay, terms }` | Public (`throttle:guest-registration-card`) |
| `POST /registration-cards/{token}/sign`                                                                 | `guest.registration-cards.sign`             | JSON `{ signed: true, number, signed_at }`                     | Public (`throttle:guest-registration-card`) |

## Audit corrections

- Both signing endpoints require `expected_terms_id` from the displayed `terms.terms_id`. Reload terms if publication changed the ID. Country codes must be recognized and identity IDs must belong to the guest.
- The signing action rechecks the public token and expiry under the card lock. The guest response disables caching. Both preparation responses omit hidden stay fields, including hidden prices.
- Cached PDF downloads verify the private signature just like regeneration.
- The timestamp migration aligns signing, publication and cleaning with UTC storage. Run it with the same PostgreSQL session time zone previously used by the application to preserve existing wall times.

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
{"tool":"pest","result":"passed","tests":945,"passed":945,"assertions":7298,"duration_ms":28077}

composer audit
No security vulnerability advisories found.

npm run check:fix
pass: Found no warnings or lint errors in 64 files
```

## Open

- Slice 3 implements Housekeeping board, room/bed status lifecycle, cleaning times, Front Desk checkout & Stay View DND integration, housekeeping privacy boundaries, and print sheet PDF.
