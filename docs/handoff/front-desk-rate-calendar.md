# Front desk rate calendar

## Built

- Calendar legend, fullscreen, Today, previous and next, custom dates, 14 days, 21 days and calendar months.
- Room and plan filters, collapsible room types, pinned dates and labels, occupancy percentages, sold and sellable totals, and open units.
- Inclusion summaries and a shortcut to the plan's package and inclusions section when the property and user have access.
- Hourly starting prices, adult prices, package totals, arrival weekdays, derived rate notes and stay restrictions.
- Staged edits, discard confirmation, a warning at 200 changes, coverage notices and confirmed 12-month extensions.
- Bulk date shortcuts, room filtering, weekday selection, property weekend presets, filling base prices and single-plan day use editing.
- Shared grid and date controls for Saved prices.

## Ported from estatell

Reviewed the calendar and bulk pages, calendar model, toolbar, grid, legend, inclusions, pending edits, rate sheet, ending alerts, saved prices and bulk pricing model. Rebuilt the interactions with Roommah's components. The sibling checkout was read-only.

## Left out

The separate timeline night sheet is outside this page. The standalone bulk edit page has been retired. Existing links open the calendar modal.

## Fixed while porting

Sparse prices are indexed by date. Unpriced dates remain aligned and editable. Restriction changes preserve adult prices. Package previews use the lowest party tier for the whole stay and the existing derived rate resolver. A new test checks occupancy with blocks, bookings, multiple room types and duplicate plan links.

## Behavior changes

- Calendar navigation preserves pending edits. Leaving through a link prompts before discarding. Filters do not narrow the save batch.
- Inventory counts sellable units for room types linked to active plans. Filtering a plan does not change occupancy. A room filter narrows it to that type.
- The bulk editor replaces restrictions only when selected. This affects every date in the range. Weekday selections control prices. New prices replace the adult or hourly options for the affected dates.
- Package prices are read-only in the calendar. Extension notices exclude packages.
- Bulk edit opens in the calendar header. Save or discard queued calendar edits first. The shared unsaved changes hook now accepts an optional path for state-preserving visits. Other callers retain the default behavior.

## Frontend contract

GET rates.calendar retains rates.view and adds scoped inventory and inclusion summaries. RateCalendarPlanData includes fixed nights, package unit and allowed arrival days. RateBulkPlanData includes hourly bounds. Saving, extending and bulk edits use the existing rates.manage endpoints. Settings links use settings.manage. POST rates.calendar.bulk.preview requires rates.manage. It reads the current property's active plans and weekday prices and calculates optional draft adjustments using decimal arithmetic. No migration or booking calculation changed.

## Results

- vendor/bin/pint --dirty --format agent passed.
- vendor/bin/phpstan analyse --memory-limit=1G reported no errors.
- php artisan test --compact --parallel tests/Feature/Rates passed 60 tests with 563 assertions.
- composer audit found no security vulnerability advisories.
- npm run types:check and npm run build passed.
- Seven local Node assertions passed for bulk data including weekday overrides, zero, empty inputs, adult prices, derived and package restrictions, and hourly bounds.
- Chrome demo checks covered light and dark themes, a 375px phone, fullscreen, Today, month and 21 days, sparse rates, filters, occupancy, pending edits across ranges, cancellation and bulk date, weekend and price previews. No demo prices were saved.

## Open

Browser coverage excluded live saves, extensions and restricted accounts. The automated suite covers permissions and writes. Direct browser history navigation is not covered by the Inertia leave prompt.

## Calendar sizing and Timeline theme follow-up

- Rate calendar fills the remaining screen height. Date columns extend below compact rows to a pinned occupancy footer. Saved prices keeps its original height limit.
- Timeline uses the selected palette for confirmed and checked-in stays, day use, status previews, resizing, the legend and normal occupancy. Amber and destructive tones still identify warnings.
- Checked the footer at desktop size, in fullscreen and at 375 × 720. Checked Timeline in light and dark mode with the active palette. Other palettes and drag interactions were not individually tested.
- The parallel test runner accepts one path per run. Separate runs passed for Rates (60 tests, 563 assertions) and StayViewTest (4 tests, 79 assertions). Pint, PHPStan, Composer audit, TypeScript, production build and frontend checks passed.

- Replaced neutral Timeline group bands, weekends, occupancy tracks and the local gray border override with palette-aware styles. Verified the blue palette in light and dark modes. StayViewTest passed again with 4 tests and 79 assertions.

## Legend, pinning and local demo follow-up

- Grouped the calendar guide into availability, stay restrictions and pricing. Today stands alone with an 8 px gap before the joined 14 days, 21 days and Month options. Added a first-column pin toggle and an expanded, collapsible coverage warning.
- Tinker added five offline plans to Standard Queen at Demo City Hotel RH1101, plus a Breakfast charge item, transaction code and plan inclusions. Existing rates were left alone. This is local data only. Hot Room ends on 3 January 2027 to demonstrate the extension warning.
- Chrome showed the warning, both pin states, joined controls, guide, inclusion quantity and management link, package price and hourly starting price. Checked desktop and phone widths. Did not extend prices.
- Rates passed 60 tests with 563 assertions. Pint, PHPStan, audit, TypeScript and build passed.

- Verified inclusions icon centers match single-line and wrapped plan labels at 1920px and 375px. Rates tests and build passed.

## Bulk edit modal and calendar details

- The calendar shows sold counts and collapsed plan totals. Previous and next buttons prefetch on hover or keyboard focus.
- The modal supports multiple plans and rooms, every day, weekday and weekend, individual weekdays, adult prices, hourly increments and caps. Each stay restriction can be kept or changed independently.
- Relative adjustments use the first saved price for the first listed weekday of each group. Missing prices are skipped. Every day accepts fixed prices. Previewing writes nothing. Derived plans and packages accept restrictions only.
- Chrome showed 21 weekday prices after a 10% increase for three rooms. Discard returned to the calendar. Verified multiple overnight plans, Hot Room hours and the 375px footer. No demo rates were saved.
- Nine local Node assertions passed for weekday grouping, weekend remapping, omitted rows, missing base prices, zero, restrictions and hourly bounds.
- Pint passed. PHPStan reported no errors. The parallel Rates suite passed 61 tests with 576 assertions. Composer audit found no advisories. TypeScript, frontend checks and production build passed.

## Bulk edit follow-up

- The leave prompt now offers Save changes, Keep editing and Discard changes. Saving uses the modal's submit path. Pending navigation resumes only after success.
- Minimum and maximum stay each support keep, set and clear. Inline checks enforce whole nights from 1 to 365 and reject a maximum below the minimum. Both save buttons use the same validation.
- Collapsing per-guest rows preserves their prices. Turning off per-room adult pricing removes the draft overrides for that plan and room only. The action label identifies removal.
- Chrome verified invalid and corrected limits, both Save button states, Keep editing, per-room draft removal and discard. No live save was made. Per-guest payload behavior was checked locally. Thirteen Node assertions passed.
- Rates passed 61 tests with 576 assertions. Pint, PHPStan, Composer audit, TypeScript and the production build passed.
