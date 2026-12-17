# Admin Properties directory

## Built

The shared OfficeTabs segmented variant powers status tabs with counts and inline desktop reset controls, search, type and partner filters, sortable columns and owner and partner names.

## Ported from estatell

None. This updates Roommah's existing directory.

## Left out

Other directories are outside this review.

## Behavior changes

Status links preserve filters across reload, Back and Forward in Chromium. Direct selects properties without a partner. Status counts span pages. Code, Property and Created support sorting.

## Frontend contract

GET /admin/properties (admin.properties.index) renders admin/properties/index with paginated property rows, filters, status counts and select options. Existing admin access and creation flow remain in place.

## Results

- Pint passed. PHPStan reported no errors.
- Property tests passed with 24 tests and 263 assertions.
- Composer audit found no security vulnerability advisories.
- TypeScript passed. Vite built in 5.92s.
- Chromium returned one demo hotel with Live, Hotel and Direct selected and name sorting retained.

## Open

Reviewed at 1440px and 390px. The default OfficeTabs variant remains available. Full guest onboarding and assistive technology testing were outside this directory change.
