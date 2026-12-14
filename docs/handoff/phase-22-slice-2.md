# Phase 22 slice 2: Guest chat and front desk inbox

## Built

- Lobby and stay chat send JSON and store encrypted text by property and thread. Browser sessions own their threads; stay chat also requires the current SelfCheckIn grant. The model sees only the current text and up to four recent text turns, without common contact numbers, emails or URLs.
- Guests request the front desk explicitly. While staff are handling a thread, messages reach the inbox without a model call. A new handover notifies only active staff with `front-desk.view` in that property.

## Ported from estatell

| estatell feature        | Roommah file                             | Change                                                                        |
| ----------------------- | ---------------------------------------- | ----------------------------------------------------------------------------- |
| Guest chat and handover | `SendChatMessage`, `GuestChatController` | JSON instead of streaming; locally managed history and explicit guest action. |
| Chat inbox              | `StaffChatController`, `ChatThreads`     | Property-scoped queue, detail and resolve; no staff replies inside chat.      |

## Left out

Chat contacts, external API, quote links, usage, cap and retention are not in this slice. No new write tools or changes to SelfCheckIn middleware.

## Fixed while porting

A thread ID does not authorize access. Feature tests cover another browser, property, the lobby path to a stay thread, and grant revocation.

## Behavior changes

Handover requires guest action rather than model authority. Provider failure points the guest to the front desk without exposing the provider error.

## Frontend contract

| Method and path                                       | Route                           | Response                                          | Access                            |
| ----------------------------------------------------- | ------------------------------- | ------------------------------------------------- | --------------------------------- |
| GET/POST `/self-check-in/{property}/ai/messages`      | `ai-assistant.lobby.show/store` | `{thread, turns}` / `{thread, turn}`              | Browser session, enabled property |
| GET/POST `/self-check-in/{property}/stay/ai/messages` | `ai-assistant.stay.show/store`  | Same                                              | Existing stay session             |
| GET `/p/{property}/ai-chats`                          | `ai-assistant.inbox.index`      | `ai-assistant/inbox`, `threads: ChatThreadData[]` | `front-desk.view`                 |
| GET `/p/{property}/ai-chats/{thread}`                 | `ai-assistant.inbox.show`       | `{thread, turns}`                                 | `front-desk.view`                 |
| POST `/p/{property}/ai-chats/{thread}/resolve`        | `ai-assistant.inbox.resolve`    | 204                                               | `front-desk.view`                 |

GET chat accepts optional `thread_id` (UUID). POST accepts optional `thread_id`, required `message` (1–2,000 characters) and optional `handover` (boolean). A missing thread starts a new chat on POST; a foreign thread is 404. Chat returns `ChatThreadData` and `ChatTurnData`. Show the standard privacy notice before collecting text; pattern redaction cannot detect all personal data.

## Results

Pint passed. PHPStan passed with no errors. Parallel assistant tests: 21 passed, 79 assertions, on `roommah_ai_test` with SDK fakes only.

## Open

Frontend integration belongs to the owner. No real provider was called. Final audit covers all slices.
