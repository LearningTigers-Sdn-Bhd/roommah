# Handoff: Phase 10, Slice 6 — Close, invoice, reopen, and print settings

- **Baseline SHA:** `2d1a217` (Phase 10 starting SHA: `80d6ca40d34a2df94dd52fe73a6a13a17377a7ed`)
- **Branch:** `main`
- **Commit:** `a0b8366`

## What was built

- **Migrations & Models**
    - `database/migrations/2026_12_12_110001_create_print_settings_tables.php`: adds `print_settings` (font, font_size, table_style, letterhead/document switches, trimmed non-empty `footer_text` and `bank_details` CHECK constraints) and `print_setting_taxes` (property-scoped tax registration numbers shown on printed headers). Reuses the existing `property_document_prefix_histories` table.
    - `database/migrations/2026_12_12_110002_create_folio_invoice_issues_table.php`: adds append-only `folio_invoice_issues` with a unique `(property_id, invoice_number)` index and an immutable `BEFORE UPDATE OR DELETE` PostgreSQL trigger so issued invoice numbers are never modified, deleted, or reused.
    - `App\Models\Property\PrintSetting`, `App\Models\Folio\FolioInvoiceIssue`, `App\Models\Folio\Folio::invoiceIssues()`, `Database\Factories\Property\PrintSettingFactory`.
    - `App\Enums\Property\PdfFont`, `App\Enums\Property\PdfFontSize`, `App\Enums\Property\PdfTableStyle`.
- **FolioLock contract & provider**
    - `App\Services\Folio\Contracts\FolioLock` (`lockReason(Folio $folio): ?string`) and default `App\Services\Folio\NullFolioLock` bound in `App\Providers\FolioServiceProvider` (registered in `bootstrap/providers.php`), ready for Phase 21 E-Invoicing without upward dependencies.
- **Lifecycle Actions & Guards**
    - `App\Services\Reservations\FolioCloseGuard`: refuses closure when applicable units are in-house (Master: any in-house unit; Unit: its own in-house unit; ThirdParty: allowed while units are in-house) or when `ScheduledFolioRows` routes incoming unposted charges to the folio.
    - `App\Actions\Reservations\CloseFolio`: locks the folio with `lockForUpdate()`, checks `FolioStatus::Open`, `FolioCloseGuard`, and `FolioBalance::forFolio === '0.00'`, then transactionally issues a fresh `DocumentType::Invoice` number via `NextDocumentNumber`, appends `FolioInvoiceIssue`, and transitions the folio to `Closed`. Any refusal or exception rolls back cleanly and consumes no sequence number.
    - `App\Actions\Folio\ReopenFolio`: locks the folio, checks `FolioStatus::Closed` and `FolioLock::lockReason()`, transitions to `Open` (clearing active `invoice_number`, `closed_at`, `closed_by` while preserving every prior `FolioInvoiceIssue` row).
    - `App\Actions\Folio\VoidFolio`: locks the folio, refuses non-open folios or folios with posted lines, transitions empty open folios to `Voided`.
    - `App\Actions\Property\UpdatePrintSettings`: updates `print_settings` and syncs property-scoped `print_setting_taxes` under lock.
- **Ledger-backed Invoice & Receipt PDFs**
    - `App\Services\Reservations\FolioInvoiceBuilder` & `resources/views/pdf/folio-invoice.blade.php`
    - `App\Services\Payments\PaymentReceiptBuilder` & `resources/views/pdf/payment-receipt.blade.php`
    - Rendered strictly through `App\Support\SafePdfFactory` (remote resources, PHP, and JavaScript disabled; restricted `chroot`).

## Frontend contract

All routes live under `routes/staff/folio.php` (`auth`, `property.access`, `scopeBindings()`) and `routes/staff/property.php` (`auth`, `property.access`, `can:settings.manage`).

| Method & URI                                                                                      | Route name                             | Permission            | Behavior / Props                                                                                                                                          |
| ------------------------------------------------------------------------------------------------- | -------------------------------------- | --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/close`                         | `reservations.folios.close`            | `folio.close`         | Redirects back with `status` (includes issued invoice number) or `errors.folio`                                                                           |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/reopen`                        | `reservations.folios.reopen`           | `folio.reopen`        | Redirects back with `status` or `errors.folio`                                                                                                            |
| `POST /p/{property:code}/reservations/{reservation}/folios/{folio}/void`                          | `reservations.folios.void`             | `folio.close`         | Redirects back with `status` or `errors.folio`                                                                                                            |
| `GET /p/{property:code}/reservations/{reservation}/folios/{folio}/invoice.pdf`                    | `reservations.folios.invoice`          | `folio.print-voucher` | Streams PDF for Closed folios with an invoice number; 404 for Open/Voided or foreign folios                                                               |
| `GET /p/{property:code}/reservations/{reservation}/folios/{folio}/payments/{payment}/receipt.pdf` | `reservations.folios.payments.receipt` | `payment.record`      | Streams PDF for non-refund payments; 404 for refunds or foreign payments                                                                                  |
| `GET /p/{property:code}/settings/printing`                                                        | `property.settings.printing`           | `settings.manage`     | Inertia `settings/printing/edit` with `settings`, `taxes`, `options` (`fonts`, `font_sizes`, `table_styles`); read-only (does not insert defaults on GET) |
| `PUT /p/{property:code}/settings/printing`                                                        | `property.settings.printing.update`    | `settings.manage`     | Validates `UpdatePrintSettingsRequest` (including property-scoped `tax_ids.*`) and redirects back with `status`                                           |

Selected rows can be printed with `GET /p/{property:code}/reservations/{reservation}/folios/{folio}/voucher` (`reservations.folios.voucher`) or `GET /p/{property:code}/reservations/{reservation}/units/{unit}/voucher` (`reservations.units.voucher`). Both require `folio.print-voucher`. Send `lines[]` with live posted row IDs and `scheduled[]` with statement row keys, up to 100 combined. The unit route accepts scheduled rows only. Both stream a PDF with a guest and a hotel copy.

## Behavior changes vs estatell

- **New invoice number on reclose (Phase 10 spec override):** Unlike estatell (which reused a folio's original invoice number after reopen), Roommah always issues a fresh `DocumentType::Invoice` number when closing a reopened folio and preserves every prior issue record in the immutable `folio_invoice_issues` table.
- **No write-on-GET for print settings:** `PrintSetting::forProperty()` returns unsaved defaults when a property has not yet configured printing, rather than mutating the database during a GET request.

## `09-folio-test-cases.md` coverage summary

- **Covered in Phase 10 (Slices 1–6):** A1–A7, A10, A14, C1–C6, C8–C10, C12, D1–D3, D5, F1–F8 (statement, projected totals, discounts, reversals, payments, surcharges, refunds, voids, concurrency races, tax waivers/corrections, routing/moves/splits, the credit-move portion of SEC-14, manual batches, charge edits, opening balances, close/reopen/void, invoice/receipt/voucher PDFs, print settings).
- **Deferred to designated later phases:**
    - **Phase 11 (Front desk & checkout):** A8, A9, A11–A13 (checkout flows, group checkout SEC-14 follow-up, room move, undo checkout, early checkout/extend, cancellation/no-show fees E1–E6, E8, D6).
    - **Phase 15–17 (Booking engine, Curlec, OTA channels):** A8a, C11, D8, D9.
    - **Phase 19 (City ledger / AR):** B1–B13 and C7 (master billing mode with AR), D4 and D7.
    - **Phase 21 (E-Invoicing):** Real `FolioLock` implementation for LHDN-locked folios.

## Verification

- `vendor/bin/pint --dirty --format agent`: passed
- `vendor/bin/phpstan analyse --memory-limit=1G`: `[OK] No errors`
- `php artisan test --compact --parallel`: `867 passed (6456 assertions)` (22.8s), including `tests/Feature/Folio/CloseInvoiceAndPrintSettingsTest.php` (6 tests, 63 assertions, including the two-connection PostgreSQL concurrent close race test)
- `composer audit`: `No security vulnerability advisories found.`
- `npm run check:fix` & `composer ci:check`: verified before push (see final delivery report)

## Audit changes

- The folio statement, booking summary and emailed PDF attachment use one ledger snapshot during generation. Exact-money tests check that posting a scheduled night moves it into the posted total without counting it twice. Incomplete projections are reported and prevent folio close.
- Credit moves verify both sides of a replay against the original property, source, targets and amounts. Generic reversal and transfer refuse payment-kind lines. Splits that would change the posted net or a tax total are refused.
- Payment retries must name their original folio or unit. Payment quotes reject a surcharge-inclusive amount that exceeds the ledger column limit.
- Guest payer names require `guests.view`. A folio with an active routing rule cannot be voided.
- Added tests for voucher selection, permissions and property scope, charge corrections, lock order, retry boundaries, and tax-rounding conservation.

Audit verification passed. `composer ci:check` reported zero PHPStan errors and 872 passing tests with 6,524 assertions. `composer audit` reported no security vulnerability advisories.

## Open work

- Phase 11 must apply property-scoped keys and `posting_group` ownership checks to `CheckOutGroup` (remaining Phase 11 portion of SEC-14).
- Phase 21 will bind its real `FolioLock` implementation over `NullFolioLock`.
- Arrival-import deposit refusal remains intact until Old system payment and migration-window rules arrive.
