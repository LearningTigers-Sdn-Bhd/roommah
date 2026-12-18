# Room view redesign

## Done

- State filter uses the shared segmented `OfficeTabs` with counts.
- Room cards use the shared `Card`, `StatusBadge` and `Button`. No new visual components.
- Each stay is a tinted band by state: guest, party size, nights or departure, outline Check in or Check out. Guest name opens the stay sheet.
- Plan stay (or Block), Mark clean and Do not disturb (business date only) are icon buttons in the card header with tooltips. There is no card footer.
- Page uses the shared staff shell. Toolbar is one row like Timeline, with filters always visible. Groups wrap and fill their row, with a count pill and a divider line.
- One-stay cards show stay dates, reference, guests, group and "Free after check-out". Two-stay cards stay compact. Guest band code lives in `room-card-stay.tsx`.
- Removed the Timeline view button.
- `StatusBadge` takes an optional `icon`. `DESIGN.md` now requires reusing existing components.

## Behavior changes

- "Stay" and "Folio" buttons moved from the card into the stay sheet.
- Mark clean and Do not disturb are new on this page (needs `housekeeping.update`).

## Verified

- `npm run types:check`, `npm run build`, Front desk feature tests: 45 passed.
- Lint and format pass on the changed files. `npm run check` fails only on the untracked `roommah-preview.html` and `.jsx`, which are not part of this work.

## Open

- Compared with estatell production in Chrome. Not run in a browser after the latest layout changes. Dark mode and phone width are unchecked.
- Card widths differ between groups because each group fills its row.
- The state filter is not kept in the URL.
- No backend change.
