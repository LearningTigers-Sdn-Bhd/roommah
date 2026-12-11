# Phase 02 slice 3: Staff and invitations

## Built

- Added `staff_invitations` table with partial unique open-invitation index `(property_id, email) WHERE accepted_at IS NULL AND revoked_at IS NULL`, lowercase email CHECK, and single-resolution CHECK (cannot be both accepted and revoked).
- Added `StaffInvitation` model (`VALID_HOURS = 72`, hidden `token_hash`), `StaffInvitationFactory`, morph map alias (`staff_invitation`), and encrypted queued `StaffInvitationNotification` (`ShouldQueue`, `ShouldBeEncrypted`, `afterCommit()`).
- Added `PropertyOwners` and `PropertyStaff` services (`property_memberships` alone decides who works where — no `users.property_id` column).
- Added `InviteStaff`, `BulkInviteStaff` (up to 50 rows, all-or-nothing transaction), `CreatePropertyWithOwner` (admin property creation now invites the first Owner by email with no initial password, closing SEC-01), `ResendStaffInvitation`, `RevokeStaffInvitation`, `AcceptStaffInvitation` (locks invitation row, uses invitation email exclusively, single-use, 72h expiry), `AssignStaffRole`, `DeactivateStaff` (per-property membership deactivation; deactivates user account only when no active membership remains), and `ReactivateStaff`.
- Extended `DeleteOwnAccount` so any user with a `property_memberships` row is refused from deleting their account on the profile page, protecting the last active Owner.
- Wired `AdminPropertyStoreController` on `POST /admin/properties` (in `Staff` module to preserve one-way `Staff -> Property` direction), `StaffController`, `StaffInvitationController`, and public guest `AcceptInvitationController` (`/invitations/{token}`, throttled `6,1`).

## Ported from estatell

| estatell file                                       | Roommah file                                    | Change                                                                                                                                                       |
| --------------------------------------------------- | ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `app/Actions/Staff/InviteStaff.php`                 | `app/Actions/Staff/InviteStaff.php`             | 72-hour expiry (was 7 days); enforces `RoleGuard::canAssignRole` on server; throws `ActionRefused`; encrypted notification; sets `activity_log.property_id`. |
| `app/Actions/Staff/AcceptStaffInvitation.php`       | `app/Actions/Staff/AcceptStaffInvitation.php`   | No `users.property_id`; uses `property_memberships` only; email strictly from invitation; row locked via `lockForUpdate()`.                                  |
| `app/Actions/Staff/DeactivateStaff.php`             | `app/Actions/Staff/DeactivateStaff.php`         | Throws `ActionRefused` with clear messages; sets `activity_log.property_id`.                                                                                 |
| `app/Actions/Staff/ReactivateStaff.php`             | `app/Actions/Staff/ReactivateStaff.php`         | Throws `ActionRefused`; sets `activity_log.property_id`.                                                                                                     |
| `app/Actions/Staff/AssignStaffRole.php`             | `app/Actions/Staff/AssignStaffRole.php`         | Enforces `RoleGuard::canAssignRole` on server (Owner-only for Owner + no missing permissions); throws `ActionRefused`.                                       |
| `app/Services/Staff/PropertyOwners.php`             | `app/Services/Staff/PropertyOwners.php`         | Ported `isOwner` and `hasActiveOwnerOtherThan` scoped by `property_memberships` and morph alias.                                                             |
| `app/Actions/Onboarding/CreatePropertyForOwner.php` | `app/Actions/Staff/CreatePropertyWithOwner.php` | Dropped initial passwords and partners (SEC-01); always invites first Owner by email with 72h hashed token.                                                  |

## Left out

- Temporary passwords (`users.temporary_password*`, `CreateStaffWithTemporaryPassword`, `BulkCreateStaff`, `ExportTemporaryPasswords`, `ResetTemporaryPassword`) — cut per SEC-01.
- `users.property_id` home property column — replaced entirely by `property_memberships`.
- CSV/XLSX bulk upload parser — bulk invite accepts structured `rows` of `{email, role_id}` up to 50 rows.

## Fixed while porting

| ID or new | Problem                                                                                                                          | Fix                                                                                                                                                                                                     | Test                                                                                          |
| --------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| SEC-01    | estatell stored recoverable temporary passwords and allowed creating owners with initial passwords                               | Removed all temporary/initial password flows; all staff and initial owners join via single-use SHA-256 hashed 72h email invitations                                                                     | `tests/Feature/Staff/StaffInvitationTest.php`, `tests/Feature/Property/AdminPropertyTest.php` |
| New       | Invitation notification in estatell was queued in plain text carrying the raw token                                              | Implemented `ShouldBeEncrypted` on `StaffInvitationNotification`                                                                                                                                        | `tests/Feature/Staff/StaffInvitationTest.php`                                                 |
| New       | Server did not block inviting/assigning roles containing permissions the actor lacked, or losing last Owner via profile deletion | Enforced `RoleGuard::canAssignRole` in `InviteStaff`, `BulkInviteStaff`, `ResendStaffInvitation`, `RevokeStaffInvitation`, `AssignStaffRole`; refused `DeleteOwnAccount` for any user with a membership | `tests/Feature/Staff/StaffInvitationTest.php`, `tests/Feature/Staff/StaffLifecycleTest.php`   |

## Behavior changes

- Invitation links expire in **72 hours** (instead of 7 days in estatell).
- `POST /admin/properties` now requires `owner_email` and sends an owner invitation email instead of accepting a password.
- Users with any `property_memberships` row cannot delete their own account via the profile page.

## Frontend contract

| Method and URL                             | Route name                            | Page component                                            | Props (Data class)                                                                           | Permission   |
| ------------------------------------------ | ------------------------------------- | --------------------------------------------------------- | -------------------------------------------------------------------------------------------- | ------------ |
| `GET /admin/properties/{property}/owner`   | `admin.properties.owner.show`         | `admin/properties/owner`                                  | `property` (`code`, `name`), `hasOwner`, `invitation` (`StaffInvitationData` or null)        | `admin`      |
| `GET /invitations/{token}`                 | `invitations.show`                    | `auth/accept-invitation` or `auth/invitation-unavailable` | `email`, `propertyName`, `roleName` (when usable)                                            | `guest`      |
| `GET /p/{code}/settings/staff`             | `property.settings.staff.index`       | `property/settings/staff`                                 | `tab` (`active`), `staff` (`StaffMemberData[]`), `assignableRoles` (`RoleData[]`)            | `staff.view` |
| `GET /p/{code}/settings/staff/deactivated` | `property.settings.staff.deactivated` | `property/settings/staff`                                 | `tab` (`deactivated`), `staff` (`StaffMemberData[]`), `assignableRoles`                      | `staff.view` |
| `GET /p/{code}/settings/staff/invited`     | `property.settings.staff.invited`     | `property/settings/staff`                                 | `tab` (`invited`), `invitations` (`StaffInvitationData[]`), `assignableRoles` (`RoleData[]`) | `staff.view` |

| Form route                                                                  | Fields and rules                                                                                     | On success                                     | On refusal                                                           |
| --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | ---------------------------------------------- | -------------------------------------------------------------------- |
| `POST /admin/properties/{property}/owner` (`admin.properties.owner.invite`) | `owner_email` (req, email). Resends or replaces the first Owner invitation                           | Redirect `admin.properties.owner.show`         | 422 (`property_has_owner`, `email_already_registered`) / `admin.2fa` |
| `POST /admin/properties` (`admin.properties.store`)                         | `name` (req, max 150), `type` (`PropertyType`), `owner_email` (req, email), `country_code` (2 alpha) | Redirect `admin.properties.show`               | 422 / `ActionRefused` (`email_already_registered`) / `admin.2fa`     |
| `POST /invitations/{token}` (`invitations.accept`, throttled `6,1`)         | `name` (req, max 255), `password` (req, confirmed, `Password::defaults()`)                           | Signs user in, redirects `dashboard`           | 422 / `ActionRefused` (`invitation_unavailable`)                     |
| `POST /p/{code}/settings/staff/invitations`                                 | `email` (req, email), `role_id` (req, int)                                                           | Redirect `property.settings.staff.invited`     | 422 / 403 `ActionRefused`                                            |
| `POST /p/{code}/settings/staff/invitations/bulk`                            | `rows` (array 1..50 of `{email, role_id}`)                                                           | Redirect `property.settings.staff.invited`     | 422 / 403 `ActionRefused` (atomic: 0 saved)                          |
| `POST …/invitations/{staffInvitation}/resend`                               | none                                                                                                 | Redirect `property.settings.staff.invited`     | 404 / 403 / 422                                                      |
| `DELETE …/invitations/{staffInvitation}`                                    | none                                                                                                 | Redirect `property.settings.staff.invited`     | 404 / 403 / 422                                                      |
| `PUT /p/{code}/settings/staff/{user}/role`                                  | `role_id` (req, int)                                                                                 | Redirect `property.settings.staff.index`       | 404 / 403 / 422 (`last_owner_protected`)                             |
| `POST /p/{code}/settings/staff/{user}/deactivate`                           | none                                                                                                 | Redirect `property.settings.staff.index`       | 403 / 422 (`last_owner_protected`)                                   |
| `POST /p/{code}/settings/staff/{user}/reactivate`                           | none                                                                                                 | Redirect `property.settings.staff.deactivated` | 403 / 422                                                            |

Audit fix: changing the role of, deactivating or reactivating staff also answers 403 (`staff_outranks_actor`) when they hold permissions the actor lacks. Reactivating answers 422 (`staff_not_in_group`) when they now work outside the property group.

## Results

```text
npm run check:fix -> pass: Formatting completed for checked files; 0 warnings/errors in 65 files
npm run check -> pass: All 117 files are correctly formatted; 0 warnings/errors
npm run types:check -> pass (tsc --noEmit)
pint -> passed
phpstan -> passed (0 errors)
pest -> passed (131 tests, 131 passed, 839 assertions)
composer audit -> No security vulnerability advisories found.
```

## Open

- True concurrent acceptance of the same invitation token across two simultaneous HTTP requests is guarded in PostgreSQL by `SELECT ... FOR UPDATE` (`lockForUpdate()`) inside `AcceptStaffInvitation`; Pest feature tests verify sequential replay refusal rather than two simultaneous OS-level connections.
