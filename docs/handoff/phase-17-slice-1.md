# Phase 17 slice 1: Unit owners and dated ownership

## Built

- Property-scoped owner directory: create, edit, archive. Individual and company owners.
- Dated ownership of a room (`room_owner_contracts`): assign, end, correct the share. Both ends inclusive, no end means ongoing.
- Encrypted owner bank account, masked in every listing.
- Portal login invitation foundation: single-use token (hash only, 72 hours), existing-login pending link, resend, revoke on removal or archive.
- Property settings: show amounts to owners, revenue base, default share. OTA commission per OTA booking source.
- `UnitOwners` Pennant flag, platform-admin switch, `unit-owners` route middleware.
- Permissions `owner_statements.view` and `owner_statements.manage` (granted to Owner, Manager, Finance). Used from slice 3.

## Ported from estatell

| estatell file                                                                                                           | Roommah file                                                        | Change                                                                                               |
| ----------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| `Actions/UnitOwners/CreateUnitOwner`, `UpdateUnitOwner`, `ArchiveUnitOwner`                                             | `app/Actions/Owners/*`                                              | Login is saved in the same transaction. Archive revokes the link. Update logs field names only       |
| `AssignRoomOwner`, `EndRoomOwnerContract`, `SetOwnershipShare`                                                          | `app/Actions/Owners/*`                                              | Refusals throw `ActionRefused`. Assign accepts an optional `ends_on`. Room row is locked             |
| `SetUnitOwnerLogin`, `ResendUnitOwnerLinkInvitation`                                                                    | `app/Actions/Owners/SetUnitOwnerLogin`, `ResendUnitOwnerInvitation` | No temporary password (SEC-01). Token hash plus expiry. New email has no user until it activates     |
| `SetOwnerRevenueBase`, `SetOwnerDefaultShare`, `SetOtaCommission`, `SetUnitOwnerAmountsVisible`, `SaveOwnerBankAccount` | `app/Actions/Owners/*`                                              | Account number uses Laravel `encrypted` cast, not CipherSweet. Owner-side bank editing is not ported |
| Migrations (many)                                                                                                       | five clean migrations                                               | One create per table, final shape                                                                    |
| `UnitOwnerScope`, calculator, portal                                                                                    | not in this slice                                                   | Slices 3 and 4                                                                                       |

## Left out

- `ResetUnitOwnerTemporaryPassword`, "Copy sign-in message": temporary passwords are cut (SEC-01, D-010).
- Owner-side bank editing and owner payment claims: the portal is read only.
- CipherSweet: not an approved package (`docs/packages.md`).
- `HasOwnerRelations` trait carries the two new `Property` relations because `Property.php` is at 298 lines.

## Fixed while porting

| ID or new | Problem                                        | Fix                                                                                             | Test                                                                   |
| --------- | ---------------------------------------------- | ----------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| New       | estatell checks "same property" only in code   | Composite foreign keys `(room_id, property_id)` and `(unit_owner_id, property_id)`              | `RoomOwnershipTest` (foreign room, foreign owner)                      |
| New       | Overlap relied on one code check               | Row lock on the room plus exclusion constraint, constraint violation mapped to the same refusal | `OwnershipRaceTest` (two processes), `RoomOwnershipTest` database test |
| New       | Share range only in the form                   | CHECK 0 to 100 on the column, `decimal:0,2` rule                                                | `RoomOwnershipTest` share dataset                                      |
| New       | OTA commission on a non-OTA source             | CHECK `type = 'ota' OR ota_commission_percent = 0` plus Action refusal                          | `OwnerSettingsTest`                                                    |
| New       | Activity log could carry bank or identity data | Log holds field names and last four digits only                                                 | `OwnerBankAccountTest`, `UnitOwnerStaffTest`                           |
| New       | Unchanged saves logged                         | Every save compares dirty fields first                                                          | `UnitOwnerStaffTest`, `OwnerBankAccountTest`, `OwnerSettingsTest`      |

## Behavior changes

- Owner login by email never creates a password. A new email receives a link and chooses its own password. This replaces estatell's temporary password.
- Users carry a CHECK that an admin cannot also be a unit owner login.
- Archiving an owner revokes the open login link at once.
- One open invitation per owner, per login and per email at a property (partial unique indexes).

## Schema

| Migration                                                 | Content                                                                                                                                                                |
| --------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `2026_12_15_010000_create_unit_owners_table`              | `unit_owners`: kind, individual and company fields, `identity_number` and `pic_identity_number` encrypted, unique active name per property, `(id, property_id)` unique |
| `2026_12_15_010100_create_unit_owner_users_table`         | `users.is_unit_owner`, `unit_owner_users` (hash token, status, partial unique indexes on open rows)                                                                    |
| `2026_12_15_010200_create_unit_owner_bank_accounts_table` | One row per owner, encrypted `account_number`                                                                                                                          |
| `2026_12_15_010300_create_room_owner_contracts_table`     | Dates, `owner_share_percent decimal(5,2)`, gist exclusion `daterange(starts_on, ends_on, '[]')` per room                                                               |
| `2026_12_15_010400_add_owner_settings_columns`            | `property_settings`: `unit_owner_show_amounts`, `owner_revenue_base`, `owner_default_share_percent`. `booking_sources.ota_commission_percent`                          |
| `2026_12_15_010500_grant_owner_statement_permissions`     | Syncs the two new permissions into default roles                                                                                                                       |

Rollback and reapply of the five schema migrations ran on `roommah_phase17_test`.

## Financial rules in this slice

Share is `decimal(5,2)` from 0 to 100. Default 70. No money is calculated here.

## Permissions

All staff routes use `auth`, `property.access`, `property.live`, `unit-owners` (404 when the flag is off) and `can:settings.manage`. The platform switch needs `admin.2fa`. A user of another property gets 404 on every owner id, because `{unitOwner}` binds through `Property::unitOwners()`.

## Frontend contract

| Method and URL                                     | Route name                           | Page component                       | Props                                                                                                                         | Permission        |
| -------------------------------------------------- | ------------------------------------ | ------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `GET /p/{code}/settings/unit-owners`               | `settings.unit-owners.index`         | `settings/unit-owners/index`         | `owners: UnitOwnerRowData[]`, `rooms: UnitOwnerRoomOptionData[]`, `kinds`, `genders`, `defaultShare: string`, `today: string` | `settings.manage` |
| `GET /p/{code}/settings/unit-owners/configuration` | `settings.unit-owners.configuration` | `settings/unit-owners/configuration` | `showAmounts`, `revenueBase`, `revenueBases`, `defaultShare`, `otaSources: {id, name, commissionPercent}[]`                   | `settings.manage` |

Data classes: `UnitOwnerRowData` (includes `loginEmail`, `loginStatus`, `canResend`, `bank: UnitOwnerBankSummaryData|null` with `accountNumberMasked`, `units: UnitOwnerUnitData[]`), `UnitOwnerUnitData`, `UnitOwnerRoomOptionData`.

| Form route                                          | Fields and rules                                                                                                                                                           | On success                         | On refusal                                                 |
| --------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------- | ---------------------------------------------------------- |
| `POST settings.unit-owners.store`                   | `kind`, `name` (120), individual: `identity_number`, `gender`, `phone`; company: `registration_number`, `pic_*`; both: `email`, `address`; optional `notes`, `login_email` | Redirect to index, toast           | Field errors, or toast for refused login or duplicate name |
| `PUT settings.unit-owners.update`                   | Same fields                                                                                                                                                                | Toast "saved" or "Nothing changed" | Archived owner refused                                     |
| `DELETE settings.unit-owners.destroy`               | none                                                                                                                                                                       | Owner archived, link revoked       | Refused while a unit is held today or later                |
| `PUT settings.unit-owners.bank.update`              | `bank_name`, `account_name`, `account_number` (5 to 34 letters, digits, dash), optional `swift_code`                                                                       | Toast                              | Archived owner refused                                     |
| `POST settings.unit-owners.login.resend`            | none, throttle 20/min                                                                                                                                                      | Toast                              | Not pending, or sent under 5 minutes ago                   |
| `POST settings.unit-owners.units.store`             | `room_id`, `starts_on`, optional `ends_on`, `owner_share_percent`                                                                                                          | Toast                              | Overlap, bed or archived room, archived owner              |
| `POST settings.unit-owners.units.end`               | `ends_on` (last night owned)                                                                                                                                               | Toast                              | Before start, or already ended                             |
| `PUT settings.unit-owners.units.share`              | `owner_share_percent`                                                                                                                                                      | Toast                              | Field error                                                |
| `PUT settings.unit-owners.configuration.update`     | optional `show_amounts`, `revenue_base`, `default_share_percent`                                                                                                           | Toast                              | Field errors                                               |
| `PUT settings.unit-owners.configuration.commission` | `ota_commission_percent` 0 to 100, two decimals                                                                                                                            | Toast                              | Non-OTA source refused                                     |
| `POST admin.properties.unit-owners.feature`         | `active`                                                                                                                                                                   | Redirect                           | Platform admin only                                        |

## Results

Run in worktree `/Users/sienz/.codex/worktrees/roommah-owners/roommah` against `roommah_phase17_test`, after the last code edit:

- `php artisan test --compact tests/Feature/Owners`: 53 passed, 222 assertions.
- `php artisan test --compact` (full suite): 1289 passed, 11098 assertions. Baseline was 1239.
- `vendor/bin/phpstan analyse --memory-limit=1G`: 0 errors.
- `vendor/bin/pint --dirty`: passed.

## Open

- The invitation email links to `owner.invitations.show` and `owner.index`. Those routes arrive in slice 4. Until then a queued invitation for a new login would fail to render. Tests fake notifications.
- Query-count test covers the staff directory only. Portal pages arrive in slice 4.
- Changing a share after a statement exists is not blocked yet. Slice 3 adds that guard where statements exist.
