# Phase 02: Property and staff

Properties exist, staff can be invited, and nobody sees another property.

## Read

- estatell `docs/02-property/01` to `04`, `docs/03-staff/01`, `02`, `04`, `docs/01-platform/05`, `docs/20-night-audit/01`
- estatell `docs/routing.md` (property routes and middleware only)

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Property`, `Actions/Staff`, admin property Actions in `Actions/Platform`
- `Services/Property`, `Services/Staff`
- `Services/NightAudit/CurrentBusinessDate`, `FirstBusinessDate`, `NextDocumentNumber` become `Services/BusinessDates`
- `Http/Middleware/EnsurePropertyAccess`, `EnsurePropertyIsLive`

## Tables

`properties`, `property_code_counters`, `property_settings`, `property_age_groups`, `property_groups`, `property_memberships`, `property_licences`, `staff_invitations`, `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`, `business_dates`, `document_sequences`, `activity_log`, `media`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                       | Build                                                                                                                                                                                         |
| --- | --------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Property core               | Create by admin, property code from a counter under a lock, suspend and reactivate, settings, business details, logo and photos, age groups.                                                  |
| 2   | Access                      | `EnsurePropertyAccess`, route binding by code, permission team, Pennant scope. Roles in teams mode. Permission enum with only the permissions this phase uses. Each later phase adds its own. |
| 3   | Staff                       | Invite by email with a hashed, expiring, single-use token. Accept sets the password. Change role, deactivate, reactivate, resend, cancel. Bulk invite.                                        |
| 4   | Property groups             | A group of properties and staff access to more than one.                                                                                                                                      |
| 5   | Business date and numbering | Business dates per property, the current date service, document numbers taken under a lock.                                                                                                   |

## Watch out

- Permission caches leak between properties. Clear the user's loaded roles when the property changes, as estatell does.
- An Owner must not be able to remove the last Owner, or give themselves a permission they do not have.
- `Property` is a god model in estatell (755 lines). Add a relation only when something uses it.
- estatell only lists used properties; a suspended one still answers with its suspended page.

## Must be tested

- Every staff route: another property answers 404, and no permission answers 403
- An invitation cannot be used twice, after expiry, or with another email
- Two document numbers requested at once are different and in order

## Done when

Two properties exist side by side with separate staff and roles. SEC-01 and SEC-15 are closed.
