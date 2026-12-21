# Night audit: sheet and remaining estatell features

## Built

- Night audit opens as a sheet over the current page. The `/night-audit/panel` page is gone.
- Rows show guest and booking reference. Group actions: check in all, mark all no-show, assign rooms, extend, check out all.
- Fix price for a package night priced below its inclusions, with a preview.
- Night audit packet PDF.
- `night_audit.completed` webhook.
- Event booking charges that failed are listed on the sheet, with Open event and Dismiss.
- An open tab picks up a new business date after a scheduled audit.
- Completed dates on the night audit history report link to their packet.
- "Check in all" picks units, each charge, each tax and the deposit, and handles late arrivals and missing cards.
- A facility item opens the reservation's Facilities tab.

## Ported from estatell

| estatell file                                          | Roommah file                            | Change                                                            |
| ------------------------------------------------------ | --------------------------------------- | ----------------------------------------------------------------- |
| `night-audit-sheet.tsx`                                | `features/night-audit/*`                | Split by job, uses the existing panel JSON                        |
| `PackageNightRespread.php`, `FixPackageNightPrice.php` | same names                              | Cause code is `discount_exceeds_room`, not `exceeds_night_amount` |
| `NightAuditPacket.php` and view                        | `Services/Reports/NightAuditPacket.php` | Reads snapshot tables with queries                                |
| `NightAuditWebhookPayload.php`                         | `NotifyNightAuditResultJob`             | Sent from the result job                                          |

## Left out

- POS review notes and the accounting journal push: POS, Bukku and QNE are out of scope.
- Removing a tax waiver from inside "Check in all". Use the reservation.

## Behavior changes

- The notification link opens the dashboard with the sheet. It used to open raw JSON.
- The sheet no longer shows the last audit's step list and exception list on open.
- Fix price changes nightly prices and keeps the stay total. Unlike estatell, moving a hand-set price also needs Change price.

## Frontend contract

| Method and URL                                                     | Route name                             | Permission                                                      |
| ------------------------------------------------------------------ | -------------------------------------- | --------------------------------------------------------------- |
| POST `/p/{property}/night-audit/exceptions/{id}/fix-price/preview` | `night-audit.exceptions.preview-price` | `night-audit.run`, `reservations.manage`                        |
| POST `/p/{property}/night-audit/exceptions/{id}/fix-price`         | `night-audit.exceptions.fix-price`     | same, and `reservations.change-price` to correct charged nights |
| GET `/p/{property}/reports/night-audit-history/{date}/packet`      | `reports.night-audit-packet`           | `reports.view`                                                  |

## Results

- Pint: passed. PHPStan: 0 errors. `composer lint:check`: passed. `composer audit`: no advisories.
- `tests/Feature/NightAudit` 95 passed, `Webhooks` 23, `Reports` 99, `tests/Arch` 9.
- `npm run check`, `npm run types:check`, `npm run build`: passed.

## Open

- Run `php artisan migrate` on the dev database (new webhook event constraint).
- Not clicked through in a browser.
- No frontend test for the new dialogs. The payment total has one: `check-in-money.test.mjs`.
