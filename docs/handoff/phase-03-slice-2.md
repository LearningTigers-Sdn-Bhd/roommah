# Phase 03 slice 2: notification preferences

## Built

- Sparse preference tables `property_notification_settings` and `user_notification_preferences` (with `channel` CHECK constraint and no CHECK list on `type`), plus `PropertyNotificationSetting` and `UserNotificationPreference` models.
- `NotificationPreferences` resolution in strict order: mandatory -> property switch -> user choice, plus `propertyMatrix()` and `userMatrix()` builders.
- Property switch page and update endpoint at `/p/{property:code}/settings/notifications`, guarded by `property.access` and `can:settings.manage`, recording every change in `activity_log` with `property_id`.
- Account preference page and update endpoint at `/account/notifications`, behind `auth`, showing only types the user can receive at one of their active properties and refusing any change to a channel disabled by the property.
- Server-side refusal (422) for unknown types, wrong channels, mandatory types, non-boolean values, and types the user cannot receive.
- Decision `D-021` recorded in `docs/decisions.md` omitting `hidden_notification_features` and archiving.

## Ported from estatell

| estatell file                                                 | Roommah file                                                      | Change                                                                                                                         |
| ------------------------------------------------------------- | ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| `Services/Notifications/NotificationPreferences.php`          | `app/Services/Notifications/NotificationPreferences.php`          | Re-checks active membership and role/permission per property; adds `propertyMatrix()` and `userMatrix()`                       |
| `Actions/Notifications/UpdatePropertyNotificationSetting.php` | `app/Actions/Notifications/UpdatePropertyNotificationSetting.php` | Throws `ActionRefused` on invalid cells; logs changes in `activity_log` with `property_id` inside a transaction                |
| `Actions/Notifications/UpdateUserNotificationPreference.php`  | `app/Actions/Notifications/UpdateUserNotificationPreference.php`  | Throws `ActionRefused` on invalid/disabled cells; uses multi-property membership eligibility instead of a single home property |

## Left out

- `hidden_notification_features` table, `UpdateHiddenNotificationFeatures`, `NotificationFeature`, and archiving (recorded in `D-021`).
- Database CHECK list of notification types (consistent with slice 1).

## Fixed while porting

| ID or new | Problem                                                                                                             | Fix                                                                                                        | Test                          |
| --------- | ------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- | ----------------------------- |
| New       | `UpdatePropertyNotificationSetting` did not log changes in the activity log                                         | Logs `notifications.setting-updated` with `property_id`, `type`, `channel`, and `enabled`                  | `NotificationPreferencesTest` |
| New       | `UpdateUserNotificationPreference` checked a single `$user->property` instead of active memberships with permission | Checks active memberships where `NotificationRecipients::canReceive()` is true                             | `NotificationPreferencesTest` |
| New       | Route parameters `type` and `channel` could bypass form validation                                                  | `UpdateNotificationPreferenceRequest::validationData()` validates route `type` and `channel` against enums | `NotificationPreferencesTest` |

## Behavior changes

- Property notification settings require `settings.manage` instead of a separate `notification.manage` permission.
- Invalid type/channel/mandatory/property-disabled updates answer 422 via validation or `ActionRefused` rather than silently returning `false`.

## Frontend contract

For the owner, who builds the pages.

| Method and URL                                  | Route name                              | Page component                    | Props (Data class)                         | Permission        |
| ----------------------------------------------- | --------------------------------------- | --------------------------------- | ------------------------------------------ | ----------------- |
| `GET /p/{property:code}/settings/notifications` | `property.settings.notifications.index` | `property/settings/notifications` | `rows` (`NotificationPreferenceRowData[]`) | `settings.manage` |
| `GET /account/notifications`                    | `account.notifications.edit`            | `account/notifications`           | `rows` (`NotificationPreferenceRowData[]`) | `auth`            |

| Form route                                                                                                  | Fields and rules                                                                                  | On success    | On refusal                                                                                      |
| ----------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- | ------------- | ----------------------------------------------------------------------------------------------- |
| `PUT /p/{property:code}/settings/notifications/{type}/{channel}` (`property.settings.notifications.update`) | `enabled` (`required`, `boolean`); `type` (`NotificationType`), `channel` (`NotificationChannel`) | Redirect back | 403 without `settings.manage`, 404 on another property, 422 on unknown type/channel/mandatory   |
| `PUT /account/notifications/{type}/{channel}` (`account.notifications.update`)                              | `enabled` (`required`, `boolean`); `type` (`NotificationType`), `channel` (`NotificationChannel`) | Redirect back | 422 on unknown type/channel, mandatory type, unreceivable type, or channel disabled by property |

## Results

Verified via `npm run check:fix` and `composer ci:check` (Pint, PHPStan, full Pest suite, frontend lint/typecheck) after finishing this report.

## Open

- MillionSend transport and local mailbox arrive in slice 3.
