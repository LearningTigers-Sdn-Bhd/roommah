# Front desk: guest requests and guest chats

Branch `feat/front-desk-requests-chat`, on top of `feat/front-desk-guest-pages` (PR 23).

## What was done

Guest requests:

- Board with New, In progress and Done today. Oldest first. A wait of one hour or more is highlighted.
- History view keeps the old table with status filters.
- A line with the longest current wait and the median resolution time of the last 30 days (housekeeping, complaints).
- The page reloads requests and counts every 30 seconds.

- Type picker as four tiles, and the same type icons on the board, history and dialogs.
- Staff who can view guest requests get a "New guest request" notification when a guest sends one from the stay page. The text of the request is not in it.

Guest chats:

- List and conversation side by side, with guest name, room, last message and status.
- Needs reply and All chats views, filtered by where the chat started and by the date of the last message.
- Mark resolved, close chat, open the reservation, and log a request with the stay preselected.
- Waiting count in the sidebar. The list reloads every 30 seconds.

## Behavior changes

- Staff with `front-desk.view` can now read every chat, not only chats handed to the front desk. This includes support sessions.
- Housekeeping and other roles with `guest-requests.view` now have the new notification, on by default. They can turn it off.
- Closing a chat means the guest's next message starts a new chat without the earlier history.
- Guest name needs `guests.view`. The reservation link needs `reservations.view`.
- New columns `ai_threads.resolved_by` and `ai_threads.closed_at` (migration `2026_12_22_000001`).

## Not built, compared with estatell

- Staff reply box: estatell has none either.
- Contacts tab: D-AI-04 keeps no contact directory.
- Column layout editor.
- AI handover summary.
- Formatted (markdown) assistant replies: shown as plain text.

## Open

- The chat list shows the newest 100 chats, with no paging.
- `resources/js/types/generated.d.ts` is older than the PHP Data classes. The chat row type is written by hand in `features/guest-chats/types.ts`.

## Verified

Pest: AiAssistant 38, GuestRequests 8, Notifications 42, SelfCheckIn 39, Guests 75, FrontDesk 45, Arch 9. PHPStan 0 errors, `composer audit` clean, Pint, `npm run check`, types check and build pass.

Browser (desktop): board, history, new request dialog, resolve dialog, new request from a chat, chat lists and conversation. Phone width: board and history, before the last design changes.

Not clicked by hand: saving start, resolve, assign, cancel, reopen, mark resolved or close chat; the date picker; chat at phone width; dark theme.
