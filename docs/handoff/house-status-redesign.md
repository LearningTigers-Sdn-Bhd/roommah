# House status redesign

## Built

A grouped room list with movement tabs, cleaning filters, search and selected exports.
Large screens keep the time or boat beside each group. Phones put it above the rooms.
The export dialog uses the shared Dialog and file download hook. It needs a format choice and selection summary that the single-action confirmation button cannot show.

## Ported from Estatell

| Estatell file                                                                            | Roommah file                                | Change                                                                          |
| ---------------------------------------------------------------------------------------- | ------------------------------------------- | ------------------------------------------------------------------------------- |
| resources/js/pages/reports/house-status.tsx and components/pms/reports/report-screen.tsx | resources/js/pages/reports/house-status.tsx | Restored row selection, guest totals and date shortcuts. Added group selection. |
| app/Services/Reports/HouseStatusReport.php                                               | app/Services/Reports/HouseStatusRows.php    | Restored room remarks when an owner block has no note.                          |

The existing draft already covered movements, boat groups, stay-overs, owner use, print labels, setup flags, tour leaders, checkout marks, cleaning records and the PDF grid. Estatell was read only.

## Left out

The screen keeps a fixed operational layout. Estatell also lets staff reorder and hide table columns on screen. Roommah applies column settings to spreadsheets and orientation to the PDF. The PDF downloads instead of opening a separate tab.

## Fixed while porting

| Problem                                   | Fix                                              | Test            |
| ----------------------------------------- | ------------------------------------------------ | --------------- |
| Setup list could include unselected stays | Use only unit keys from the resolved PDF rows    | HouseStatusTest |
| Layout preview showed the generic report  | Use the same print view and setup list as export | HouseStatusTest |
| A missing block note hid the room remark  | Use the room remark as fallback                  | HouseStatusTest |

## Behavior changes

Moves have their own tab. The room count uses distinct assigned rooms. A move counts guests only at its destination. Unassigned entries are separate. Yesterday, Today and Tomorrow share one control based on the property business date. The toolbar uses the Housekeeping filters and collapses movement tabs to a dropdown on phones. Counts below the filters distinguish entries, distinct rooms and cleaned rooms. Cleaning progress excludes owner use and unassigned stays. All desktop groups have a sticky label at the top.

Refresh keeps the current view and filters. Staff search includes assignments before cleaning begins, then uses the recorded cleaner. Boat warnings link to the date and direction on Boat trips for users who can view and manage reservations.

Cleaning badges show progress. The time editor uses local dates and keeps removal separate from saving. Do not disturb applies on its recorded date. Priority and maintenance appear for the current business date only. The flags also print and export.

The header offers Edit layout and Export. The layout dialog separates PDF orientation from spreadsheet visibility and order. It hides alignment for House status because the grid and spreadsheet writer do not use it. Other reports still offer alignment. Actions align to the right.

The shared layout editor uses drag handles with edge scrolling. Focus a handle and use the up or down key to reorder a column. The Select all checkbox shows a dash for a partial selection. Clearing the selection disables preview and save until a column is selected. The column drag hook handles pointer capture and variable row heights because the app had no sortable list primitive.
Select all applies to visible entries. Selection survives filtering. The export dialog lists selected entries and marks hidden ones. It defaults to the selection, then filtered results, then the full day. A zero-match filter cannot silently export everything. The toolbar and export dialog are separate because the date controls, staff filters and selection review have different responsibilities.

## Frontend contract

GET `/p/{property}/reports/house-status` uses reports.show, reports.view and the existing report props plus tiles and cleaning permissions. The view query picks a movement tab.
Existing reports.pdf and reports.spreadsheet POST routes accept date and up to 500 rowKeys. Spreadsheets also take format. The existing cleaning routes handle changes. Refusals stay next to the controls.

## Results

- Pint dirty check passed. PHPStan found no errors.
- CI caught a Housekeeping dependency on Reports. Moved the report-only cleaning query into Reports. The three module direction tests and eight House Status tests passed locally after the move.
- Reports passed 107 tests with 683 assertions.
- Housekeeping passed 15 tests with 1379 assertions.
- Node passed all seven House Status and Housekeeping tests, including selection scope and turnover counts.
- Composer audit found no security advisories.
- TypeScript and production build passed.
- npm run check and composer lint:check passed.
- Checked desktop, 375 and 390 pixel phone layouts, light and dark themes, group selection, export confirmation, date shortcuts, filtering, search and reset in the local demo. Also verified the boat follow-up link, refresh, staff matching, correction dialog and hidden selection list.

## Open

No live cleaning records changed or guest exports downloaded in the browser. Restricted roles, large text, network failure and screen reader behavior still need manual verification.
