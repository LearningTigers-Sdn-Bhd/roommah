# Front desk timeline

## Built

The header and toolbar keep the staff page margins. The calendar spans the content area with fixed 84 px days. Extend days keeps the start and adds up to 30 days total when space permits. Full screen uses the entire viewport. The timeline uses half-day columns, sticky room labels, dates and occupancy totals. Rate rows follow room types when grouped by type. Staff can collapse sections and open filters on small screens.

## Ported from estatell

Reviewed the stay-view timeline, projection and unassigned lane tests read-only. Rebuilt the layout with Roommah components and existing server data. No package or backend changes.

## Behavior changes

Overlapping unassigned bookings stack by room type. Same-day turnovers share a date. Dragging consecutive free nights prefills the block end date or the reservation departure date. Reservation creation selects a room type and still requires unit assignment. Server checks remain authoritative.

Timeline settings now open in a side sheet. The browser remembers layout, status, rates and facilities visibility, folded sections, filter visibility and stay labels per user and property. Selected rate plans last for this visit. Occupancy and rate defaults save automatically for permitted staff. Done closes the sheet. The four Stay View tests passed with 74 assertions. In a separate Playwright session, changed demo occupancy from Bottom to Top, verified after reload, then restored Bottom and verified again. Rate editing opens the existing calendar in a separate tab. Activities stay on the Activity calendar.

## Results

- FrontDesk passed 45 tests and 570 assertions.
- PHPStan passed. Pint dirty check passed in test mode. Composer audit found no advisories.
- TypeScript, client and SSR builds passed on the isolated timeline snapshot. Frontend lint and Composer lint passed.
- Playwright used the local demo backend. Verified compact mode across reload, rates, full screen, move dialog cancellation and extending dates across New Year.
- Tested matching isolated server and client builds for search, reset, facilities, a two-night reservation link and a 390 px viewport. Fixed a hydration mismatch by applying browser settings after hydration.
- Chrome with demo props at 1240 px and 390 px in dark mode on mobile. Verified rate visibility, collapse and expand, and a two-night drag with a next-day checkout link.
- Local projection assertions covered clipping, overlapping and adjacent stays and unrelated rows.

## Open

Compared the signed-in Estatell and Roommah timelines for the same two weeks. Roommah now uses a single toolbar, a collapsible filter panel, full screen, housekeeping badges, guest and night counts and occupancy meters. Calendar today is highlighted separately from business date rules. Verified all 12 rooms fit on the desktop and checked filters, full screen and Escape. Booking, move and block submissions remain untested. Edge resizing and inline rate editing are outside this change.
