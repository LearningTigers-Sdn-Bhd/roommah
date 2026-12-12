# Phase 09 slice 6: Letters and emails

Starting SHA: `6ff8f03`

## Built

- Installed approved `barryvdh/laravel-dompdf` (`^3.1`, zero advisories) and built one shared `App\Support\SafePdfFactory` used by all Phase 09 PDF callers (confirmation letter, booking summary, and reservation list PDF export).
- Closed **SEC-16**: `SafePdfFactory` disables remote fetches (`isRemoteEnabled => false`), embedded PHP (`isPhpEnabled => false`), and JavaScript (`isJavascriptEnabled => false`), restricts local `chroot` to approved paths, escapes dynamic placeholder values with `e()`, and renders Markdown with `html_input => strip` and `allow_unsafe_links => false`.
- Created clean migration, enums, and models for `confirmation_letter_settings`, `confirmation_letter_blocks`, `reservation_confirmation_letters`, `booking_summary_settings`, and `property_guest_emails`.
- Built `ConfirmationLetterBuilder`, `BookingSummaryBuilder`, `SaveConfirmationLetter`, `GuestEmailTemplates`, `UpdateGuestEmailTemplate`, `ReservationGuestNotification`, and `SendReservationGuestEmail` (dispatches mail after commit via `DB::afterCommit()` inside `Context::scope(['property_id' => $property->id])` for mail-log attribution).
- Added `ReservationDocumentController`, `GuestEmailSettingsController`, and `ReservationExportController::pdf()`.
- Added `LettersAndEmailsTest` verifying SEC-16 Dompdf options, Markdown HTML/script stripping, PDF generation and permissions, template defaults/overrides/placeholder validation/reset, and property-scoped email delivery and activity logging with fakes.

## Ported from estatell

| estatell file                                                          | Roommah file                                                                   | Change                                                                                                         |
| ---------------------------------------------------------------------- | ------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------- |
| `Services/Property/PropertyPdf.php` + scattered PDF builders           | `app/Support/SafePdfFactory.php`                                               | One shared hardened PDF factory for all callers closing SEC-16.                                                |
| `Services/Reservations/{ConfirmationLetterBuilder,BookingSummary}.php` | `ConfirmationLetterBuilder`, `BookingSummaryBuilder`                           | Escaped all dynamic values and stripped raw HTML from Markdown; omitted package/transport/AR invoice branches. |
| `Services/Notifications/GuestEmailText.php` + `PropertyGuestEmail`     | `GuestEmailTemplates`, `UpdateGuestEmailTemplate`, `SendReservationGuestEmail` | Property-scoped template overrides with strict placeholder validation and after-commit dispatch.               |

## Left out

- `terms_documents` / registration card terms integration (Phase 11/18).
- E-invoice guest email key (Phase 21).

## Fixed while porting

| ID or new | Problem                                                                               | Fix                                                                                                                                         | Test                                                  |
| --------- | ------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- |
| SEC-16    | estatell PDF builders relied on package defaults and rendered raw HTML with `{!! !!}` | Created `SafePdfFactory` disabling remote/PHP/JS with chroot restriction, escaped dynamic placeholders, and stripped raw HTML from Markdown | `tests/Feature/Reservations/LettersAndEmailsTest.php` |

## Behavior changes

- None.

## Frontend contract

| Method and URL                                                             | Route name                                | Action                                           | Permission            |
| -------------------------------------------------------------------------- | ----------------------------------------- | ------------------------------------------------ | --------------------- |
| `GET /p/{property:code}/reservations/export/pdf`                           | `reservations.export.pdf`                 | Stream filtered reservation list PDF             | `reservations.view`   |
| `GET /p/{property:code}/reservations/{reservation}/confirmation-letter`    | `reservations.confirmation-letter.pdf`    | Stream confirmation letter PDF                   | `reservations.view`   |
| `PUT /p/{property:code}/reservations/{reservation}/confirmation-letter`    | `reservations.confirmation-letter.update` | Save per-reservation letter override             | `reservations.manage` |
| `DELETE /p/{property:code}/reservations/{reservation}/confirmation-letter` | `reservations.confirmation-letter.reset`  | Reset letter to template                         | `reservations.manage` |
| `GET /p/{property:code}/reservations/{reservation}/booking-summary`        | `reservations.booking-summary.pdf`        | Stream booking summary PDF (`?without_prices=1`) | `reservations.view`   |
| `POST /p/{property:code}/reservations/{reservation}/email`                 | `reservations.email.send`                 | Queue confirmation or summary email with PDF     | `reservations.manage` |
| `GET /p/{property:code}/settings/guest-emails`                             | `settings.guest-emails.index`             | List property guest email templates              | `settings.manage`     |
| `PUT /p/{property:code}/settings/guest-emails/{email}`                     | `settings.guest-emails.update`            | Save guest email template override               | `settings.manage`     |
| `DELETE /p/{property:code}/settings/guest-emails/{email}`                  | `settings.guest-emails.reset`             | Reset guest email template to default            | `settings.manage`     |

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel
Tests:    832 passed (6086 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None for this slice.

## Audit corrections

- Identifying reservation PDFs and the send-email action also require `guests.view`. Company booking summaries sent to guests omit prices and payment instructions.
- PDFs respect the cancellation and payment detail switches. The booking summary labels the posted ledger balance. With the owner’s approval, projected totals including scheduled charges and taxes move to Phase 10.
- The audit added the property-scoped cancellation term and step tables. Online confirmation will populate those snapshots when booking-engine support is built.
