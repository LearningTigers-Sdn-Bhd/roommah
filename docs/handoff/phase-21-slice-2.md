# Phase 21 slice 2: e-invoices (LHDN MyInvois)

## Built

- Per-property e-invoice settings. Secrets (client secret, certificate, private key) use encrypted casts and are hidden from JSON. The settings page only says whether each secret is saved.
- Hotel (supplier) details, with a list of what is missing. Nothing is filled in for the hotel.
- Folio e-invoices to a company buyer (TIN and BRN required). One live e-invoice per folio, enforced by a partial unique index. Asking again returns the live record and sends nothing.
- Send once: a claim on the record means a second caller sends nothing. A timeout or dropped connection leaves the record pending, and only the status check may move it on.
- Status check. A pending record whose answer was lost is looked up by its number before anything is marked invalid. A record LHDN never shows after 10 minutes becomes invalid, and can be sent again.
- Cancel a valid e-invoice inside 72 hours of validation. Refused after that, and refused while a live credit note references it.
- Credit and refund notes against a valid folio e-invoice, capped at what is left.
- City ledger e-invoices: a company's live City ledger invoice goes to LHDN under its own number, with the stay's lines. While it is live, the stay cannot be sent on its own (D-041).
- Monthly general public summary for the previous month. One line per stay, at most 100 stays a document. Stays over RM 10,000 are listed and left out. A stay in a live summary is not e-invoiced separately.
- Scheduled runs: status check every five minutes, monthly summary on the 1st at 04:00 Malaysia time. Both use `withoutOverlapping` and `onOneServer`.
- MyInvois HTTP client with timeouts (`app/Integrations/MyInvois`), a fake for tests and local runs, and an offline mode that sends nothing.
- Permissions `einvoice.view` and `einvoice.manage`, given to Manager and Finance.

## Ported from estatell

| estatell file                                                                                        | Roommah file                                                               | Change                                                                                  |
| ---------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| `Services/EInvoice/MyInvoisClient.php`                                                               | `app/Integrations/MyInvois/MyInvoisHttpGateway.php`                        | Same v1.0 endpoints. Timeouts. The secret is never in a cache key or a message.         |
| `Services/EInvoice/DocumentEncoder.php`                                                              | `app/Services/EInvoice/DocumentEncoder.php`                                | Same base64 and SHA-256.                                                                |
| `Services/EInvoice/FolioDocumentBuilder.php`, `ReportableLines.php`                                  | `FolioReportLines`, `EInvoiceDocumentBuilder`                              | Rebuilt small. Reversed lines and reversals excluded.                                   |
| `Services/EInvoice/SupplierDetails.php`                                                              | `app/Services/EInvoice/SupplierDetails.php`                                | No fallback to the property. Gaps are listed.                                           |
| `Actions/EInvoice/SubmitFolioEInvoice.php`, `SendEInvoiceToLhdn.php`                                 | `app/Actions/EInvoice/SubmitFolioEInvoice.php`, `SendEInvoiceDocument.php` | Record saved under the settings lock. The call to LHDN is made outside any transaction. |
| `Actions/EInvoice/RefreshEInvoiceStatus.php`                                                         | `app/Actions/EInvoice/RefreshEInvoiceStatus.php`                           | Same look-up window and 10-minute limit.                                                |
| `Actions/EInvoice/CancelEInvoice.php`                                                                | `app/Actions/EInvoice/CancelEInvoice.php`                                  | Same 72-hour rule.                                                                      |
| `Actions/EInvoice/IssueEInvoiceCreditNote.php`, `Services/EInvoice/CreditNoteSplit.php`              | `app/Actions/EInvoice/IssueEInvoiceCreditNote.php`                         | Cap kept. SST split not built (see Left out).                                           |
| `Actions/EInvoice/ConsolidateMonthlyEInvoices.php`, `Services/EInvoice/ConsolidatedBatchBuilder.php` | `app/Actions/EInvoice/SubmitMonthlySummary.php`                            | Merged into one action. POS not ported.                                                 |
| `Models/PropertyEInvoiceSetting.php`, `EInvoiceSubmission.php`                                       | `app/Models/EInvoice/*`                                                    | Clean models. Encrypted casts. Hidden fields.                                           |

## Left out

- **City ledger credit notes.** A credit against a City ledger invoice is not built. Only folio credit notes are.
- **POS.** Not ported: `PosOrderDocumentBuilder`, `PosOrderReportLines`, `SubmitPosWalkInEInvoice`, `ReleasePosOrdersFromEInvoice`. The POS branches in consolidation, `ReportableLines`, `BuyerResolver`, `CreditNoteDocumentBuilder`, `FolioDocumentBuilder`, `SupplierDetails` and `LhdnTaxType` were not ported.
- **Individual guest buyers.** Roommah has no guest tax fields yet. See D-036.
- **Version 1.1 signing.** Not built. See D-035.
- **Credit notes on stays with tax.** Refused until the SST split is built. The refusal says to cancel inside 72 hours instead.
- **Tax number checks** and **resubmit with a tax number** (TIN lookups). Not built.
- **Guest e-mail** of the e-invoice. Not built.
- **Rejection notices** as in-app notifications. Not built. A rejected submission shows as Invalid, with LHDN's reasons, on the submission page only.
- **Debit notes.** Not built, as in estatell.
- **Property time zone.** Every property is in Malaysia, so the monthly summary reads the month in Malaysia time. The zone is not read from the property.

## Fixed while porting

| ID or new | Problem                                                                                                   | Fix                                                                            | Test                                                     |
| --------- | --------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------ | -------------------------------------------------------- |
| new       | Route parameter `{folio}` took any length of digits. `99999999999999999999` answered 500 from PostgreSQL. | Numeric pattern `[1-9][0-9]{0,18}`.                                            | `SubmitFolioEInvoiceTest`, 403 and 404                   |
| new       | Secrets could reach JSON.                                                                                 | Encrypted casts, `#[Hidden]`, and a page that says only whether each is saved. | `SubmitFolioEInvoiceTest` (JSON), `EInvoiceSettingsTest` |

## Behavior changes

- E-invoices are off by default. A property must switch them on and complete the hotel details first.
- Production needs the confirm box. Saving production without it is refused.
- A saved certificate or private key is checked with OpenSSL first. A file OpenSSL cannot read is refused.

## Frontend contract

For the owner, who builds the pages.

| Method and URL                                                         | Route name                              | Page component                | Props                                           | Permission        |
| ---------------------------------------------------------------------- | --------------------------------------- | ----------------------------- | ----------------------------------------------- | ----------------- |
| GET `/p/{property:code}/finance/e-invoices`                            | `finance.e-invoices.index`              | `finance/e-invoices/index`    | `submissions` (paginated summaries), `property` | `einvoice.view`   |
| GET `/p/{property:code}/finance/e-invoices/settings`                   | `finance.e-invoices.settings.edit`      | `finance/e-invoices/settings` | `settings` (no secrets; `has_*` flags only)     | `einvoice.view`   |
| GET `/p/{property:code}/finance/e-invoices/{submission}`               | `finance.e-invoices.show`               | `finance/e-invoices/show`     | `submission` (summary; no document)             | `einvoice.view`   |
| PUT `/p/{property:code}/finance/e-invoices/settings`                   | `finance.e-invoices.settings.update`    | redirect                      | none                                            | `einvoice.manage` |
| POST `/p/{property:code}/finance/e-invoices/folios/{folio}`            | `finance.e-invoices.folios.store`       | redirect to show              | none                                            | `einvoice.manage` |
| POST `/p/{property:code}/finance/e-invoices/monthly`                   | `finance.e-invoices.monthly.store`      | redirect to index             | none                                            | `einvoice.manage` |
| POST `/p/{property:code}/finance/e-invoices/{submission}/refresh`      | `finance.e-invoices.refresh`            | redirect to show              | none                                            | `einvoice.manage` |
| POST `/p/{property:code}/finance/e-invoices/{submission}/cancel`       | `finance.e-invoices.cancel`             | redirect to show              | none                                            | `einvoice.manage` |
| POST `/p/{property:code}/finance/e-invoices/{submission}/credit-notes` | `finance.e-invoices.credit-notes.store` | redirect to show              | none                                            | `einvoice.manage` |

| Form route         | Fields and rules                                                                                                                                                                                                                                | On success                        | On refusal                                    |
| ------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------- | --------------------------------------------- |
| settings update    | `enabled`, `consolidation_enabled` (boolean), `environment` (offline, sandbox, production), `live_confirmed` (for production), `client_id`, `client_secret` (blank keeps the saved one), `certificate` and `private_key` (PEM), supplier fields | Redirect with toast               | Redirect with the refusal toast               |
| folio store        | none (the folio is in the URL, digits only)                                                                                                                                                                                                     | Redirect to the submission        | Refusal toast with the reason and what to add |
| monthly store      | `month` (`YYYY-MM`)                                                                                                                                                                                                                             | Redirect to the list, with counts | 422 for a malformed month                     |
| cancel             | `reason` (3 to 300 characters)                                                                                                                                                                                                                  | Redirect to the submission        | Refusal toast, for example the 72-hour window |
| credit-notes store | `amount` (up to 9 digits and 2 decimals), `refund` (boolean)                                                                                                                                                                                    | Redirect to the note              | Refusal toast with the amount left            |

## Results

Run from the worktree on branch `feat/finance-compliance`. Tests used the local database `roommah_finance_test`. Nothing called LHDN: the tests use the fake, and `Http::preventStrayRequests()` is set.

```text
vendor/bin/pint --format agent                  {"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G    {"tool":"phpstan","result":"passed","errors":0}
php artisan test tests/Feature/EInvoice         23 passed
```

## Open

- **To verify in the LHDN sandbox (owner, with real credentials):** the v1.0 JSON layout (`InvoiceLine`, `TaxSubtotal`, party blocks), the general public buyer (`EI00000000010`, classification `004`, state `17`, postcode `00000`), the document search window, the shape of rejection reasons, and the 72-hour window. The window is measured from LHDN's `validatedAt`. When LHDN gives none, we store the time we first read the answer.
- **Tax type mapping:** `SST` maps to 02 and `TTX` to 03, by the tax catalogue code. Check the catalogue codes match.
- **Amounts** are written as JSON numbers to the sen. The exact value is kept in the database.
- **Owner steps:** run one folio, one monthly summary, one rejection and one cancellation in the LHDN sandbox. Switch to production only after LHDN's confirmation.
