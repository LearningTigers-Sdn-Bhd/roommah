# Phase 03: Notifications and mail

Staff get the right message, and every email leaves a trace.

## Read

- estatell `docs/04-notifications/01`, `02`, `03`, `05`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Notifications`, `Services/Notifications`
- `Notifications/` base classes only

## Tables

`notifications`, `user_notification_preferences`, `property_notification_settings`, `hidden_notification_features`, `mail_events`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice             | Build                                                                                                                                                                   |
| --- | ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | In-app and email  | Notification type enum, recipients by permission, queued sending, read and unread.                                                                                      |
| 2   | Preferences       | Property switch, then user choice. Mandatory types cannot be turned off.                                                                                                |
| 3   | Mail and mail log | MillionSend transport, local mailbox. Record sent, failed, suppressed, delivered, bounced and complained. Prune on schedule. Delivery webhook with a checked signature. |

## Watch out

- Port a notification type only in the phase that sends it.
- MillionSend is the mail provider (D-019). The local mailbox runs only in the local environment (D-020).
- Searchable email in the log uses an HMAC column, not CipherSweet.
- Property-written text in emails is escaped.

## Must be tested

- A user without the permission, or with the type turned off, gets nothing
- A mail failure never breaks the action that sent it

## Done when

A test notification arrives in-app and by email and shows in the mail log.
