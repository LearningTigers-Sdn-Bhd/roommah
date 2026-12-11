# Phase 02 slice 4: Property groups

## Built

- Added `property_groups` table (with case-insensitive unique name index and non-blank CHECK) and nullable indexed `property_group_id` foreign key on `properties`.
- Added `PropertyGroup` model, `PropertyGroupFactory`, `Property::group()` relation, morph map alias (`property_group`), and `PropertyGroupData`.
- Added admin property group actions (`CreatePropertyGroup`, `RenamePropertyGroup`, `AddPropertyToGroup` in `Property`, and `RemovePropertyFromGroup` in `Staff` to preserve one-way `Staff -> Property` module direction) and `AdminPropertyGroupController` in `routes/admin.php` with `admin.2fa` on all writes.
- Added `GrantPropertyAccess` and `StaffAccessController` (`POST /p/{code}/settings/staff/access`, `can:staff.manage`): staff join a second property only within the same group, with an explicit role there, checked by `RoleGuard::canAssignRole` on the server. Being in a group grants no access by itself.
- Refused removing a property from its group while any user holds an active membership both at that property and at another property in the same group.

## Ported from estatell

| estatell file                                      | Roommah file                                    | Change                                                                                                                       |
| -------------------------------------------------- | ----------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `app/Actions/Platform/CreatePropertyGroup.php`     | `app/Actions/Property/CreatePropertyGroup.php`  | Moved to `Property` (Platform is L1); added case-insensitive unique check and `ActionRefused`.                               |
| `app/Actions/Platform/RenamePropertyGroup.php`     | `app/Actions/Property/RenamePropertyGroup.php`  | Moved to `Property`; added row lock, case-insensitive unique check, and `ActionRefused`.                                     |
| `app/Actions/Platform/AddPropertyToGroup.php`      | `app/Actions/Property/AddPropertyToGroup.php`   | Moved to `Property`; throws `ActionRefused`; sets `activity_log.property_id`.                                                |
| `app/Actions/Platform/RemovePropertyFromGroup.php` | `app/Actions/Staff/RemovePropertyFromGroup.php` | Moved to `Staff`; checks shared active memberships across the group without `users.property_id`; throws `ActionRefused`.     |
| `app/Actions/Staff/GrantPropertyAccess.php`        | `app/Actions/Staff/GrantPropertyAccess.php`     | Uses `property_memberships` (no `users.property_id`); enforces `RoleGuard::canAssignRole` on server; throws `ActionRefused`. |

## Left out

- Group mode dashboard and combined reports — belongs to the Group module (level 9, later phase).
- `users.last_property_id` and `users.last_property_group_id` — not needed yet.

## Fixed while porting

| ID or new | Problem                                                                                                                                 | Fix                                                                            | Test                                                                                                                      |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------- |
| New       | `GrantPropertyAccess` in estatell only checked `AssignableRoles` in the Form Request and did not check missing permissions on the actor | Enforced `RoleGuard::canAssignRole` inside `GrantPropertyAccess` on the server | `tests/Feature/Staff/PropertyGroupAccessTest.php` (`granting group access enforces 404, 403, and role escalation guards`) |

## Behavior changes

- Shared staff checks for `GrantPropertyAccess` and `RemovePropertyFromGroup` operate purely on active `property_memberships` instead of `users.property_id`.

## Frontend contract

| Method and URL               | Route name                    | Page component                | Props (Data class)               | Permission          |
| ---------------------------- | ----------------------------- | ----------------------------- | -------------------------------- | ------------------- |
| `GET /admin/property-groups` | `admin.property-groups.index` | `admin/property-groups/index` | `groups` (`PropertyGroupData[]`) | `auth`, `can:admin` |

| Form route                                                                      | Fields and rules                           | On success                               | On refusal                                                                                    |
| ------------------------------------------------------------------------------- | ------------------------------------------ | ---------------------------------------- | --------------------------------------------------------------------------------------------- |
| `POST /admin/property-groups` (`admin.property-groups.store`)                   | `name` (req, max 150)                      | Redirect `admin.property-groups.index`   | 422 / `ActionRefused` (`property_group_name_taken`) / `admin.2fa`                             |
| `PUT /admin/property-groups/{propertyGroup}` (`admin.property-groups.update`)   | `name` (req, max 150)                      | Redirect `admin.property-groups.index`   | 422 / `ActionRefused` / `admin.2fa`                                                           |
| `POST /admin/property-groups/{propertyGroup}/properties/{property}`             | none                                       | Redirect `admin.property-groups.index`   | 422 (`property_already_in_group`) / `admin.2fa`                                               |
| `DELETE /admin/property-groups/{propertyGroup}/properties/{property}`           | none                                       | Redirect `admin.property-groups.index`   | 404 / 422 (`group_has_shared_staff`) / `admin.2fa`                                            |
| `POST /p/{code}/settings/staff/access` (`property.settings.staff.access.store`) | `user_id` (req, int), `role_id` (req, int) | Redirect `property.settings.staff.index` | 404 / 403 (`role_assignment_refused`) / 422 (`staff_not_in_group`, `already_property_member`) |

## Results

```text
npm run check:fix -> pass: Formatting completed for checked files; 0 warnings/errors in 65 files
npm run check -> pass: All 118 files are correctly formatted; 0 warnings/errors
npm run types:check -> pass (tsc --noEmit)
pint -> passed
phpstan -> passed (0 errors)
pest -> passed (134 tests, 134 passed, 868 assertions)
composer audit -> No security vulnerability advisories found.
```

## Open

- None. Business dates, go-live activation, and document numbering follow in slice 5.
