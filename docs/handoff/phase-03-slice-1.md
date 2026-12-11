# Phase 03 slice 1: in-app and email notifications

## Built

- `notifications` table with a real `property_id` foreign key, no CHECK list of types, and `PropertyDatabaseChannel` storing the `NotificationType` enum value in `type`.
- `NotificationChannel`, `NotificationType` (`StaffJoined`, `PropertyWentLive`), and `NotificationInboxTab` (`All`, `Unread`) enums.
- `PropertyNotification` queued base class (`afterCommit`, `$tries = 3`, `backoff = [10, 60, 300]`, `$timeout = 30`) with delivery-time re-check of active account, active membership, permission/Owner role, and team restoration.
- `StaffJoinedNotification` (opt-out allowed, sent to active staff with `staff.manage` except the joiner) and `PropertyWentLiveNotification` (mandatory, sent to active Owners), both storing path-only links.
- After-commit domain events `StaffInvitationAccepted` (in `Staff`) and `PropertyWentLive` (in `BusinessDates`), with discovered listeners `NotifyStaffJoined` and `NotifyPropertyWentLive` (in `Notifications`) that report errors without breaking the triggering action.
- Single-query `NotificationRecipients` service (`forPermission`, `owners`, `canReceive`).
- Account inbox routes (`/account/inbox`, mark read, mark unread, mark all read) with UUID route pattern, validation, and active-property scoping.
- Shared `unreadNotificationsCount` prop on staff pages via `HandleInertiaRequests` (single query).
- Daily scheduled pruning (`notifications:prune`) of rows older than 365 days.
- `Markdown::withSecuredEncoding()` enabled globally in `AppServiceProvider` so staff-written names cannot inject HTML or Markdown links in emails (including `StaffInvitationNotification`).

## Ported from estatell

| estatell file                                        | Roommah file                                               | Change                                                                                                                                   |
| ---------------------------------------------------- | ---------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `Notifications/PropertyNotification.php`             | `app/Notifications/Notifications/PropertyNotification.php` | Moved to `Notifications` module; stores `propertyId` instead of `propertyCode`; adds `$tries`, `$timeout`, `backoff()`, `databaseType()` |
| `Services/Notifications/NotificationInbox.php`       | `app/Services/Notifications/NotificationInbox.php`         | Uses real `property_id` FK with single-query membership subquery; dropped archiving and hidden features                                  |
| `Actions/Notifications/MarkNotificationRead.php`     | `app/Actions/Notifications/MarkNotificationRead.php`       | Typed to `PropertyDatabaseNotification`, `final`, strict types                                                                           |
| `Actions/Notifications/MarkNotificationUnread.php`   | `app/Actions/Notifications/MarkNotificationUnread.php`     | Typed to `PropertyDatabaseNotification`, `final`, strict types                                                                           |
| `Actions/Notifications/MarkAllNotificationsRead.php` | `app/Actions/Notifications/MarkAllNotificationsRead.php`   | Simplified without tabs/archiving/hidden features                                                                                        |
| `Actions/Notifications/PruneNotifications.php`       | `app/Actions/Notifications/PruneNotifications.php`         | Drops archived-row branch; prunes rows older than 365 days                                                                               |

## Left out

- All other `NotificationType` cases from estatell (ported only in the phases that send them).
- `archived_at`, `ArchiveNotification`, `RestoreNotification`, and `hidden_notification_features` (not needed with two types).
- Database CHECK list of notification types (avoids a migration for every new type).

## Fixed while porting

| ID or new | Problem                                                                                                       | Fix                                                                                                                 | Test                        |
| --------- | ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- | --------------------------- |
| New       | `notifications` stored `property_code` in JSON and class names in `type`                                      | Added real `property_id` FK and `PropertyDatabaseChannel`; `databaseType()` stores enum value                       | `PropertyNotificationsTest` |
| New       | Stored notification links included host                                                                       | Store path-only URLs (`absolute: false`)                                                                            | `PropertyNotificationsTest` |
| New       | Staff-written names could inject HTML or Markdown links into emails (including `StaffInvitationNotification`) | Enabled `Markdown::withSecuredEncoding()` in `AppServiceProvider`                                                   | `PropertyNotificationsTest` |
| New       | Queued notification job had no permission team and did not restore prior team                                 | `NotificationRecipients::canReceive()` checks fresh user/membership, sets team, restores previous team in `finally` | `PropertyNotificationsTest` |
| New       | Non-UUID notification id could trigger PostgreSQL 500                                                         | Added UUID route pattern for `notification` and `Str::isUuid()` guard                                               | `NotificationInboxTest`     |
| New       | Unread count ran two queries (`activePropertyIds` + count)                                                    | Single subquery against `property_memberships`                                                                      | `NotificationInboxTest`     |

## Behavior changes

- `notifications.type` stores enum values (`staff_joined`, `property_went_live`) instead of PHP class names, and `notifications.property_id` replaces `data->property_code`.
- Inbox routes return Inertia/redirect responses (`account/inbox`) rather than JSON sheet endpoints, without archiving or feature filters.

## Frontend contract

For the owner, who builds the pages.

| Method and URL       | Route name            | Page component  | Props (Data class)                                                                                   | Permission |
| -------------------- | --------------------- | --------------- | ---------------------------------------------------------------------------------------------------- | ---------- |
| `GET /account/inbox` | `account.inbox.index` | `account/inbox` | `notifications` (paginated `NotificationItemData`), `tab` (`all` \| `unread`), `unreadCount` (`int`) | `auth`     |

Shared Inertia prop on staff pages (`/p/{property:code}/...`): `unreadNotificationsCount: number | null`.

| Form route                                                           | Fields and rules            | On success    | On refusal                                                            |
| -------------------------------------------------------------------- | --------------------------- | ------------- | --------------------------------------------------------------------- |
| `POST /account/inbox/{notification}/read` (`account.inbox.read`)     | UUID `notification` in path | Redirect back | 404 if unknown, invalid UUID, another user's, or deactivated property |
| `DELETE /account/inbox/{notification}/read` (`account.inbox.unread`) | UUID `notification` in path | Redirect back | 404 if unknown, invalid UUID, another user's, or deactivated property |
| `POST /account/inbox/read-all` (`account.inbox.read-all`)            | None                        | Redirect back | 302 to login if guest                                                 |

## Results

Verified via `npm run check:fix` and `composer ci:check` (Pint, PHPStan, full Pest suite, frontend lint/typecheck) after finishing this report.

## Open

- Notification preferences (property switch and user choice) arrive in slice 2.
