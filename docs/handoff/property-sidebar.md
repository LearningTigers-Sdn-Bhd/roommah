# Property sidebar

## Done

- Property pages use a two-level sidebar: a theme-colored rail of sections and a panel of that section's pages.
- A page joins the menu through `section` and `group` in `layouts/staff/nav.ts`. Sections are listed in `layouts/staff/sections.ts`.
- Admin and the other portals keep their sidebar.

## Behavior changes

- Menu entries moved between sections. Setup pages are under Settings.
- Breadcrumbs start with the section, not "Dashboard". `OfficePage` now names only its own steps.
- The theme is one button that cycles light, dark and system, at the foot of the rail. The bell sits after search.
- The business date shows in the panel, and in the header when the panel is hidden.
- The shared header is 1px shorter, admin included. The page behind an inset sidebar is tinted.

## Verified

- `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check` passed.
- Seen in Chrome: expanded and collapsed in light mode, expanded in dark mode.

## Open

- Phone width was not checked.
- There is no frontend test runner, so the current-page matching has no test.
