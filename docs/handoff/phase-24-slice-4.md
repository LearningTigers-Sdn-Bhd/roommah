# Phase 24 slice 4: Backend cleanup

## Built

- Searched class references across application code, database files, bootstrap, config and routes. Reviewed framework discovery and test references before removing candidates. Removed AssignOwnerRole, DailyOverviewData and four obsolete fallback implementations. Removed two bindings superseded by the booking and city ledger providers.
- Removed Chisel and Sail after checking repository references and Composer dependencies. Composer removed only those two packages. Disabled unused temporary URL routes for the private local disk.
- Reviewed permission usage outside the enum and default role definitions. Retired channel.manage and folio.view-manual-entries. Existing rows are preserved. The role and session props omit retired permissions.

## Ported from estatell

None.

## Left out

No stored permission data deleted. No frontend files changed. The owner-controlled generated staff types still list the two retired names. Keep the existing Laravel AI version pin.

## Fixed while porting

- Production had no HostResolver binding. Webhook tests had supplied a fake. Registered SystemHostResolver and tested the guard without a fake or an external request.
- PackageBookingRequest checks facilities access for selected and default activities before creation. An explicit empty selection still allows a reservation without activities. The action reloads the authorized IDs under the property and rate plan.

## Behavior changes

Two unused permissions disappear from the role editor. Private storage has no framework-generated temporary URL routes. The existing package creation endpoint still returns 403 for missing facilities permission and 404 for unavailable activities.

## Frontend contract

POST /p/{property}/packages (packages.store) accepts the same fields. Omitting activity_ids uses the defaults. An empty list selects none. No new routes or props.

## Results

- Pint passed. PHPStan reported zero errors. Composer audit found no security vulnerability advisories.
- Full parallel suite passed. 2,029 tests and 21,190 assertions.
- Composer validation passed with the existing warning about the exact Laravel AI version.
- The cut-list grep matched only the arrival-import rejection list and its test fixture. The source name matched four explanatory comments.
- Gitleaks scanned 251 commits. The same seven reviewed matches remained. No additional finding.

## Open

Static references cannot prove all dynamic usage. No staging deployment, paid service, external provider test or staging race was attempted. Owner approval is required before the deployment slice.
