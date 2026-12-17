# Platform admin: System pages

## Built

- Mail log and sign-in log use the same status tabs, filters, responsive rows and pagination as the admin directories. Delivery details highlight errors.
- Administrators separates access from two-factor setup. Invitations have a review step.
- Platform settings explains both choices for each policy, shows why R2 may be unavailable and previews changes before saving.

## Ported from estatell

None. Reused Roommah components.

## Left out

No changes to navigation, permissions or external tools.

## Fixed while porting

| Problem                                        | Fix                                                                                           | Test                                                                                |
| ---------------------------------------------- | --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Log totals ignored search, dates and property. | Count matching rows before applying the selected outcome. Use the same counts for pagination. | MailLogTest and AdminSignInLogTest cover a zero-result tab with a matching sibling. |

## Behavior changes

Status tabs replace the separate totals and dropdown. The logs share the Properties search and reset controls. Search runs as you type. Property, date and page-size changes apply immediately. Counts follow the filters. Both logs display and filter by Malaysia time (MYT). Platform timestamps use Malaysia time when no property time zone applies. Stored timestamps remain UTC. Invite now opens a dialog. Settings allows discarding unsaved changes.

## Frontend contract

All pages require platform admin access. Existing read-only restrictions still apply.

| Method and URL                  | Route name              | Page component          | Props                                                          |
| ------------------------------- | ----------------------- | ----------------------- | -------------------------------------------------------------- |
| GET /admin/mail-log             | admin.mail-log.index    | admin/mail-log/index    | AdminMailEventData page, counts, filters, statuses, properties |
| GET /admin/mail-log/{mailEvent} | admin.mail-log.show     | admin/mail-log/show     | AdminMailEventData                                             |
| GET /admin/sign-in-log          | admin.sign-in-log.index | admin/sign-in-log/index | AdminSignInEventData page, counts, filters, results            |
| GET /admin/admins               | admin.admins.index      | admin/admins/index      | PlatformAdminData list                                         |
| GET /admin/settings             | admin.settings.edit     | admin/settings/edit     | PlatformSettingsData                                           |

| Form route            | Fields and rules                           | On success                             | On refusal                     |
| --------------------- | ------------------------------------------ | -------------------------------------- | ------------------------------ |
| admin.admins.store    | Name and unused email, max 255 each        | Send setup link and close dialog       | Keep input and show reason     |
| admin.admins.destroy  | Another active administrator, not the last | Refresh list                           | Show reason                    |
| admin.settings.update | Approval boolean and configured media disk | Refresh settings and show confirmation | Keep selections and show error |

## Results

- Pint: passed. PHPStan: passed, 0 errors. Composer audit: No security vulnerability advisories found.
- Pest for the toolbar and time zone changes: MailLogTest 12 passed, AdminSignInLogTest 5 passed, AdminPropertyTest 18 passed, AdminDashboardTest 6 passed, StaffPropertySettingsTest 2 passed. Total: 43 passed, 883 assertions. Earlier access and settings checks: PlatformSettingsTest 2 passed, PlatformAdminAccessTest 4 passed, AdminTwoFactorTest 7 passed.
- TypeScript and both Node formatting tests passed. Production build passed with warnings about chunks above 500 kB and plugin timings.
- In a browser set to Los Angeles, the mail detail for 14 Dec 16:05 UTC showed 15 Dec 00:05 MYT. Checked filter changes, calendars, page size, Back and Forward.
- Chromium: desktop and 375 px, light and dark, reduced motion. Checked mail details, pagination, search, status tabs, no matches, reset, invitation review and cancel, keyboard focus return, disabled R2, settings confirmation and discard.

## Open

No real invitations, access removals or settings changes made in the browser. Write paths and two-factor restrictions covered by feature tests.
