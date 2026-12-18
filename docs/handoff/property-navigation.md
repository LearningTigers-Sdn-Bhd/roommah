# Property navigation

## Built

Reordered the existing staff sidebar and linked existing pages. No styling, forms or routes changed.

## Ported from estatell

Used FrontDeskNavigation, ProductsNavigation, FinanceNavigation, ReportsNavigation and SettingsNavigation as references for staff/nav.ts and sections.ts.

## Left out

POS is outside Roommah's scope. No staff changelog page or standalone AI settings screen was available.

## Fixed while porting

Split the catalogue and city ledger links into individual destinations. Checked 54 fixed URLs and two sample report URLs for uniqueness and matching routes.

## Behavior changes

Front desk includes Events and both Roommah dashboards. Products contains setup. Reports includes Meal counts. House status appears once under Front desk, in Rooms.

## Frontend contract

The shared reportMenu prop uses ReportRegistry categories and labels for staff with reports.view. Others receive an empty array. ReportFrameworkTest checks both cases.

## Results

- Staff 45 passed, Property 36 passed, Reports 99 passed.
- Pint passed. PHPStan reported no errors. Composer audit found no security advisories.
- npm run check, npm run types:check, npm run build and composer lint:check passed.

## Open

No interactive browser check.
