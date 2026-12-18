# Front desk timeline

## Built

The header and toolbar keep the staff page margins. The calendar spans the content area with fixed 84 px days. Extend days keeps the start and adds up to 30 days total when space permits. Full screen uses the entire viewport. The timeline uses half-day columns, sticky room labels, dates and occupancy totals. Rate rows follow room types when grouped by type. Staff can collapse sections and open filters on small screens.

## Ported from estatell

Reviewed the stay-view timeline, projection and unassigned lane tests read-only. Rebuilt the layout with Roommah components and existing server data. Reviewed Estatell’s edge handles, resize rules, hover card and stay sheet. Roommah now returns stay times and the primary guest’s nationality code with the existing query. Nationality follows guest visibility. No package added.

## Behavior changes

The timeline fills the inset and hides the Facilities group when the server returns no rows. Free cells center the plus sign in the available space. The room dialog uses the active theme and keeps blocking in the same dialog. It shows when the block ends and asks for notes when the reason is Other. Room assignment still happens separately.

Desktop users can hover for a stay summary or open the details sheet. The sheet loads the reservation folio only with permission. Bars use status borders and omit the flag for missing nationality. Narrow bars can shorten the name.

Staff with permission can drag the visible ends of a confirmed stay or adjust departure for a checked-in stay on desktop. The preview shows the dates, night count and server totals before confirmation. Dragging the middle still moves a confirmed booking. Escape cancels resizing.

Overlapping unassigned bookings stack by room type. Same-day turnovers share a date. Dragging consecutive free nights prefills the block end date or the reservation departure date. Reservation creation selects a room type and still requires unit assignment. Server checks remain authoritative.

Timeline settings now open in a side sheet. The browser remembers layout, status, rates and facilities visibility, folded sections, filter visibility and stay labels per user and property. Selected rate plans last for this visit. Occupancy and rate defaults save automatically for permitted staff. Done closes the sheet. The four Stay View tests passed with 79 assertions. In a separate Playwright session, changed demo occupancy from Bottom to Top, verified after reload, then restored Bottom and verified again. Rate editing opens the existing calendar in a separate tab. Activities stay on the Activity calendar.

## Results

- FrontDesk passed 45 tests and 575 assertions. Facilities passed 37 tests and 377 assertions.
- Headless Chrome verified both edges in both directions, Escape, center dragging, hover actions, mobile sheet layout, the compact booking dialog, and opening the block form. A checked-in fixture verified absent nationality, restricted folio and reservation actions, and departure-only resizing.
- Intercepted the final date request in the isolated production build. Its dates and fingerprint matched the server preview. No booking was modified.
- PHPStan passed. Pint dirty check passed in test mode. Composer audit found no advisories.
- TypeScript, client and SSR builds passed on the isolated timeline snapshot. Frontend lint and Composer lint passed.
- Playwright used the local demo backend. Verified compact mode across reload, rates, full screen, move dialog cancellation and extending dates across New Year.
- Tested matching isolated server and client builds for search, reset, facilities, a two-night reservation link and a 390 px viewport. Fixed a hydration mismatch by applying browser settings after hydration.
- Chrome with demo props at 1240 px and 390 px in dark mode on mobile. Verified rate visibility, collapse and expand, and a two-night drag with a next-day checkout link.
- Verified 59 free cells and 27 checkout cells in Chrome. Checked the themed room dialog at 1920 and 375 px, including Back, discard, and required notes. Intercepted a block request across New Year and verified the dates and reason without saving.
- Local projection assertions covered clipping, overlapping and adjacent stays and unrelated rows.

## Open

Compared the signed-in Estatell and Roommah timelines for the same two weeks. Roommah now uses a single toolbar, a collapsible filter panel, full screen, housekeeping badges, guest and night counts and occupancy meters. Calendar today is highlighted separately from business date rules. Verified all 12 rooms fit on the desktop and checked filters, full screen and Escape. Booking, move and block submissions remain untested. Date confirmation was intercepted before writing. Inline rate editing remains outside this change.
