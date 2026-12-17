# Sign-in landing and workspace switcher

## Done

- `/dashboard` sends staff to the last opened group (2 or more live properties still open to them), else the last opened property, else the first by name.
- A non-live property's owner goes to onboarding.
- New columns `users.last_property_id` and `users.last_property_group_id`, saved on page visits only.
- The header switcher lists "All properties" (groups) and "Switch property", on staff and group pages.

## Behavior changes

- The "Your properties" picker is gone. `/dashboard` renders a page only for a user with no property.
- "Property groups" is reached through the switcher.
- Unlike estatell, there is no "home property" fallback: Roommah users have no `property_id`.

## Verified

- Feature tests passed: DashboardTest, Staff, Owners, Onboarding, Group, Accounts, Property, Platform, Partner, Portal. Arch tests passed.
- `pint`, `phpstan`, `composer audit`, `npm run check`, `npm run types:check`, `npm run build` passed.

## Open

- Not checked in a browser while signed in.
