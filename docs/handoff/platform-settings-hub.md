# Platform settings

## Built

The labelled settings menu contains General and Administrators. General keeps go-live approval and media storage. Administrator invitations, removal and two-factor checks remain available. The sidebar no longer has a separate Administrators entry.

## Ported from estatell

None.

## Left out

Removed the substitute guest email, AI and channel panels and their backend changes. Both local migrations were rolled back after confirming the added fields were unchanged. Property settings and existing connections were left intact.

## Behavior changes

The old administrator URL redirects to the settings section. Unsaved edits trigger a warning on navigation.

## Frontend contract

GET /admin/settings uses PlatformSettingsData. PUT /admin/settings requires two-factor authentication. GET /admin/settings/administrators uses the existing admin list. Invite and removal routes are unchanged.

## Results

Chrome confirmed only General and Administrators appear in the settings menu. The focused tests passed with 14 tests and 163 assertions. Type checking and the tests passed on a separate rerun after a timeout. Pint, PHPStan, Composer audit, frontend checks and build passed. Dark mode was not verified.
