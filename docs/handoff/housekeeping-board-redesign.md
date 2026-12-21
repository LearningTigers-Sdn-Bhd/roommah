# Housekeeping board redesign

## Built

The board groups rooms by wing or type, or shows one list. Status links keep the current local filters during navigation. Staff can search, sort, assign, start and finish cleaning, and select rooms by row, group or visible list. The room panel holds bed and room status actions, notes, flags, cleaning history and corrections. The export menu uses the selection first, then the visible rooms.

The shared PageHeader, OfficeTabs, EnumSelect, Sheet, Collapsible, Dialog, ConfirmButton and status badges supply the controls. A feature-specific row combines the cleaning action and dorm details in a responsive grid. The shared FilterBar requires submission and the shared table does not provide this stacked phone layout.

## Ported from estatell

Compared the sibling checkout read-only against Roommah's working tree, including existing unfinished changes. Every main action in Estatell's housekeeping routes has a Roommah route. The old Roommah page exposed room and bed status, assignment and filters. Most of the gap was in the page.

| Estatell file                                                   | Roommah file                                         | Change                                                                                         |
| --------------------------------------------------------------- | ---------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| routes/housekeeping.php                                         | routes/staff/housekeeping.php                        | Existing property-scoped routes cover the board actions, time editing and downloads.           |
| resources/js/pages/housekeeping/index.tsx                       | resources/js/features/housekeeping/room-board.tsx    | Rebuilt grouped list, selection, movement filters, sorting and exports with Roommah controls.  |
| resources/js/components/pms/housekeeping/cleaning-cell.tsx      | resources/js/features/housekeeping/cleaning-cell.tsx | Connected the in-progress Roommah cleaning controls and added dates for overnight corrections. |
| resources/js/components/pms/housekeeping/bulk-remark-dialog.tsx | resources/js/features/housekeeping/bulk-dialog.tsx   | One dialog handles all eight actions and keeps failed rooms selected.                          |

## Left out

Estatell remembers reordered screen columns, configures print columns and can match the two. Roommah uses a fixed responsive layout with guest and note visibility options. Downloads use fixed server columns and can include authorized guest names even when hidden on screen. The spreadsheet omits cleaning times and priority reasons. The PDF shows the latest cleaning. View settings reset on refresh.

Estatell also combines multiple movement filters, sorts individual columns in both directions, summarizes dorm movement by bed, shows bed block reasons and dates, and links directly into room blocking. Roommah uses one task filter, preset sorts, bed statuses and a link to the room blocks page. The separate House Status report and historical housekeeping log were outside this page redesign.

## Fixed while porting

| Problem                                        | Fix                                                                        | Test                                                                       |
| ---------------------------------------------- | -------------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| Bulk notes could lose text past 500 characters | Append under the status row lock and return a per-room refusal on overflow | HousekeepingPortedFeaturesTest checks mixed success and unchanged old text |
| Overnight corrections could use the board date | Send local start and finish dates and allow a separate finish date         | HousekeepingPortedFeaturesTest checks an earlier open cleaning             |

## Behavior changes

Guest names start hidden on the list. Staff can still see permitted names in details. Dirty rooms offer quick start. A do-not-disturb room opens details first. Clearing priority also clears its reason. Removal of a cleaning requires confirmation.

## Frontend contract

GET `/p/{property}/housekeeping` renders `housekeeping/index` with board, staff and capability flags. Viewing and exporting use housekeeping.view. Changes use housekeeping.update, inspection uses housekeeping.inspect and manual corrections use housekeeping.edit-times. Existing Wayfinder actions submit JSON. After success the board reloads. Validation and per-room failures stay visible. The priority note migration was already present and marked as run locally.

## Results

- Pint dirty check passed.
- PHPStan reported no errors.
- Housekeeping feature tests passed, 13 tests and 1,372 assertions.
- House Status feature tests passed, 5 tests and 24 assertions.
- Node housekeeping tests passed, 4 tests.
- Composer audit found no security advisories.
- TypeScript, production build, npm check and Composer lint passed.
- Chrome with simulated Inertia data passed desktop and 390 px phone checks, including light and dark previews, grouping, no matches, status navigation, room panel, a simulated bulk update and read-only controls. Phone document overflow was zero.

## View and room panel refinement

The View popover uses the shared ToggleGroup, EnumSelect and Switch. Reset restores room grouping, room number order, hidden guest names and visible notes without changing the task filters. Room details show one title, a dated header, an assignment row and quieter secondary actions. Done takes visual priority over Mark clean during active cleaning. No status rules changed.

Chrome fixture checks at 1440 and 360 px covered grouping, sorting, visibility, reset, Escape, the open cleaning state and note editing. The repeat checks passed for 13 housekeeping tests, four Node tests, TypeScript, Pint, PHPStan and Composer audit.

## Staff search and confirmations

Single assignment, bulk assignment and cleaning corrections use the shared searchable Combobox. Its optional trigger attributes keep visible labels and validation messages connected. Clean uses blue and Inspected stays green. Start, restart, finish, add, edit and remove now confirm success after the board refreshes. Existing refusals stay inline.

Chrome with simulated requests verified the empty search result, partial name, Enter selection, assignment save, both start paths and finish notifications. The housekeeping suite passed 13 tests with 1,372 assertions. All four Node tests, TypeScript, PHPStan, Pint and Composer audit passed.

## Tab placement across pages (separate local changes)

Reservations, Room Blocks, Housekeeping and most directories already present tabs before filters. House Status, Room View and Daily Report now follow that order. Property Staff places status tabs to the left of search when space allows and above search when stacked. No filter logic or backend contracts changed.

Chrome with sample data verified all four pages at 1440 and 390 px without horizontal document overflow. House Status search and reset passed. The targeted PHP run passed 60 tests and 813 assertions. All four Node tests, TypeScript, PHPStan, Pint and Composer audit passed.

## Final board review

Reset filters now keeps grouping, sorting and display preferences. PDF totals and spreadsheet rows use the same selected-room query. Bulk changes and exports reject mixed-property selections before writing or downloading. The two regression tests failed before these fixes and passed afterward.

The targeted PHP run passed 39 tests and 1,625 assertions. Four frontend tests, PHPStan and Composer audit passed. A Chrome fixture confirmed reset restored all 12 rooms and retained the grouping. The bulk dialog fit a 360 px viewport. The House Status report and other pages are outside the board commit.

## Open

The browser checks used fixtures. Live staff writes, real downloads in Chrome, assistive technology and enlarged text were not verified. Other work on House Status and the shared cleaning controls was present in this checkout.
