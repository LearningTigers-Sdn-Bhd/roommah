# Porting rules

How to take one feature from estatell (`../estatell/estatell`, commit `352deaf75`, read-only) and build it clean here.

## Steps for one feature

1. **Read the estatell feature doc** named in your phase file. It explains the rules faster than the code does.
2. **Find the entry points:** the route, the controller method, the Action. Follow only what they call.
3. **Read the matching tests** in estatell `tests/Feature/{Module}`. They are the real specification.
4. **Decide what is needed.** Use the test below. Write down what you leave out.
5. **Check [security.md](security.md)** for known problems in that area.
6. **Write it clean** in the folder from [architecture.md](architecture.md). Migration, model, factory, Action or Service, request, controller, route.
7. **Port the useful tests,** plus tests for anything you fixed.
8. **Search for leftovers:** unused imports, unused methods, config keys nobody reads, references to anything in the cut list.

If the estatell doc and the estatell code disagree, follow the tested code and note it in the handoff report.

## Is this code needed?

Copy it only if every answer is yes.

- Does a Roommah route, job, listener or scheduled task reach it?
- Does it belong to this phase, or does this phase break without it?
- Is it outside the cut list?
- Is there no Laravel feature, installed package or existing class here that does it already?

Unsure means no. It is easy to add later and hard to remove.

## Cut list: never port

| Cut                                  | Where it is in estatell                                                                                                                                              | Why                                                                                  |
| ------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| POS                                  | `*/Pos/*`, every `Pos*` class, `pos_*` tables, `routes/pos.php`, `qr.php`, `receipt.php`, `api/pos`, `config/pos.php`, terminal mode middleware, `pos.*` permissions | Owner's decision                                                                     |
| Loyverse                             | `drop_loyverse_tables` migration, `LOYVERSE_*` settings                                                                                                              | Owner's decision                                                                     |
| Bukku, QNE and the accounting module | `*/Accounting/*`, `accounting_*` tables, `config` keys, daily journal job                                                                                            | Owner's decision. No provider is left, so the module has no use. See D-004 and D-011 |
| wastays migration                    | `*/Onboarding/Wastays/*`, `*Wastays*` commands, `import_links`, `SaveOldFolios`, `OldFolioPage`                                                                      | One-time import from an older product                                                |
| Demo and sample hotels               | All seeders except `AdminSeeder`, `AmenitySeeder`, `OtaChannelSeeder`, `SiteTemplateSeeder`; `BlockOnDemo`, `isDemo`                                                 | Not product code                                                                     |
| Public marketing site                | `*/Landing/*`, SEO routes, contact form, `contact_enquiries`                                                                                                         | Frontend, built by the owner                                                         |
| estatell docs sign-in                | `DocsAuth*`, `DOCS_*`                                                                                                                                                | Belongs to estatell                                                                  |
| OTA extranet passwords               | `PropertyOtaCredential` and everything around it                                                                                                                     | Security. See SEC-02                                                                 |
| Readable temporary passwords         | `temporary_password*` columns, `Export*TemporaryPasswords`, password slips                                                                                           | Security. See SEC-01                                                                 |
| Theme settings                       | `property_appearance_settings`                                                                                                                                       | Frontend. Add if the owner asks                                                      |

## Where cut code touches kept code

Remove these branches when you port the file.

| File in estatell                                                                                                                                                  | Remove                                                                                             |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `bootstrap/app.php`                                                                                                                                               | POS and demo middleware, `terminal_mode_locked`, `PosTerminal` in the error page                   |
| `Providers/AppServiceProvider.php`                                                                                                                                | `IssueRoomQrSession`, `RevokeRoomQrSessions`, `ReleasePosOrdersFromEInvoice`, the `wastays:` mute  |
| `Actions/Payments/ProcessCurlecEvent.php`                                                                                                                         | `PosOnlinePayment`, `ConfirmPosDynamicQr`, `CompleteQrOnlinePayment`, the `qr_code.credited` event |
| `Actions/Folio/ReverseLine.php`, `TransferLines.php`, `PostPrecalculatedCharge.php`, `PostPosFolioCredit.php`                                                     | POS guards. Drop `PostPosFolioCredit`                                                              |
| `Services/Folio/FolioStatement.php`, `LineTaxes.php`, `Models/FolioLine.php`                                                                                      | POS order relation and links                                                                       |
| `Actions/NightAudit/Steps/CloseAndOpenNext.php`, `Data/NightAudit/NightAuditSheetData.php`                                                                        | POS shift checks                                                                                   |
| `Actions/NightAudit/RunNightAudit.php`                                                                                                                            | `PushDailyJournalJob`                                                                              |
| `Actions/EInvoice/ConsolidateMonthlyEInvoices.php`, `Services/EInvoice/ConsolidatedBatchBuilder.php`, `FolioDocumentBuilder.php`, `Models/EInvoiceSubmission.php` | POS orders. Drop `SubmitPosWalkInEInvoice`, `ReleasePosOrdersFromEInvoice`                         |
| `CityLedger` Actions                                                                                                                                              | `QueueCompanyBillingSync`, `ReconcileCompanyBilling`                                               |
| `Http/Controllers/Reservations/ReservationController.php`, `ReservationUnitStayController.php`                                                                    | POS charges                                                                                        |
| `Middleware/AuthenticateApiToken.php`, `ReplayIdempotentRequest.php`, `ApiIdempotencyKey`, `StoreIdempotentResponse`, `IdempotentResponses`                       | `PosApiClient`                                                                                     |
| `PermissionEnum`, `DefaultRoleEnum`, `PlatformFeature`, `NotificationFeature`, `DocumentType`, `EInvoiceScenario`, `NavigationContext`, `Navigation/*`            | POS and accounting cases                                                                           |
| `Actions/Concierge/CheckInConciergeStay.php`                                                                                                                      | A leftover Wastays reference                                                                       |

After every slice this must print nothing:

```bash
grep -rniE 'bukku|loyverse|wastays|\bqne|posorder|posoutlet|App\\(Actions|Services|Models)\\Pos' app config database routes tests
```

## Features that arrive later

Some core classes call a module from a later phase. Leave the call out and add it in that phase. Do not port an empty stub.

| Core code                          | Calls                                      | Added in phase |
| ---------------------------------- | ------------------------------------------ | -------------- |
| Reservations, Rates                | Packages and meals                         | 23             |
| Reservations, FrontDesk, Dashboard | Boats, Transfers, Facilities               | 23             |
| Availability                       | Booking holds                              | 16             |
| Folio, FrontDesk, Guests           | Webhooks, e-invoice locks                  | 21             |
| FrontDesk                          | Door lock and welcome messages on check-in | 18             |
| Reservations                       | Company credit checks                      | 19             |

Dorm beds and day use are the exception. They run through the core room, rate and availability code, so port them in place, behind the `BedRoomTypes` flag and the plan type. Adding them later would mean reopening every one of those classes.

## Migrations

estatell has 458 migrations, most of them edits to earlier ones. **Do not copy them.** Write one clean `create_*_table` per table with its final columns, constraints and indexes.

To see a table's final shape, search every migration that mentions it, newest last:

```bash
grep -l "'room_types'" ../estatell/estatell/database/migrations/*.php
```

Read CHECK constraints, partial unique indexes and exclusion constraints too. They are easy to miss, and they are what prevents double bookings. Leave out columns that only serve cut features.

## Names

Keep estatell's names for tables, columns, enums, permissions and route names (`Room`, `RoomType`, `Folio`). It makes auditing possible. Rename only when the old name is wrong, and list it in the handoff report. Replace the brand: no `estatell` or `ES` property code prefix in code. Use `RM` (D-007).

## Splitting estatell's god files

| estatell file                                                                                         | Lines    | Build instead                                                                |
| ----------------------------------------------------------------------------------------------------- | -------- | ---------------------------------------------------------------------------- |
| `Enums/ReportKey.php`                                                                                 | 1,191    | An enum with cases only, plus one definition class per report                |
| `Services/Reservations/UnitActionPreview.php`                                                         | 1,086    | One preview class per action: cancel, no-show, move, change dates, and so on |
| `Services/Folio/FolioStatement.php`                                                                   | 829      | Line query, row builder, totals                                              |
| `Services/Reservations/ReservationDirectory.php`                                                      | 828      | Filters, list query, counts, money columns                                   |
| `Models/Property.php`                                                                                 | 755      | Keep only relations that are used. Media rules move to `PropertyMedia`       |
| `Http/Controllers/Reservations/ReservationController.php`                                             | 694      | List, page, create, cancel, documents                                        |
| `Services/Folio/MoveChargesPreview.php`                                                               | 687      | Candidates, routing choice, totals                                           |
| `Http/Controllers/Rates/RatePlanController.php`                                                       | 568      | Plan, archive, reorder, company access                                       |
| `Http/Requests/Reservations/StoreBookingRequest.php`                                                  | 563      | Request, plus rule classes per section and a mapper to the Data object       |
| `Actions/FrontDesk/CheckOutGroup.php` and `GroupCheckOutPreview.php`                                  | 487, 478 | Settle, check out, refund, log                                               |
| `Providers/AppServiceProvider.php`                                                                    | 484      | Focused providers and discovered listeners                                   |
| `Services/Dashboard/PerformanceSummary.php`                                                           | 471      | One class per metric                                                         |
| `Services/Folio/ManualFolioPreview.php`                                                               | 464      | Lines, taxes, settlement                                                     |
| `Actions/Channels/IngestChannelBooking.php`                                                           | 459      | Create, modify, cancel                                                       |
| `Http/Controllers/Reservations/ReservationBookingController.php`, `ReservationUnitStayController.php` | 456, 442 | By resource                                                                  |
| `Actions/Reservations/AddUnit.php`                                                                    | 442      | Assignment, pricing, nights                                                  |
| `Services/Channels/Channex/ChannexDriver.php`                                                         | 428      | One client per Channex resource                                              |
| `Http/Middleware/HandleInertiaRequests.php`                                                           | 346      | Shared props only. Navigation is frontend work                               |

Any other file over 300 lines gets the same treatment.

## Other patterns to replace

| estatell pattern                                        | Count        | Use instead                                                                 |
| ------------------------------------------------------- | ------------ | --------------------------------------------------------------------------- |
| `app(Class::class)` in business code                    | 346          | Constructor injection                                                       |
| `(float)` casts, many on money                          | 249          | `BigDecimal` and `decimal:2` casts. Floats only for coordinates and display |
| Hand-written `DB::beginTransaction()` and `rollBack()`  | 36 files     | `DB::transaction()`, with `ActionRefused` thrown to roll back               |
| `idempotency_key LIKE 'prefix:%'` to find related lines | Many         | A `posting_group` column (uuid), scoped by property                         |
| `Schedule::call(fn () => app(...))`                     | 12           | A command or job                                                            |
| Union types listing every API token owner               | 2 middleware | One `ApiTokenOwner` contract                                                |
