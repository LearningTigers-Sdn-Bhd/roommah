# Phase 22 slice 4: Message API, usage, and retention

## Built

- Added an authenticated property message API. A two-factor platform admin can allow API use and issue, rotate, or revoke its bearer token. API threads are isolated from browser and stay threads; API has no stay access.
- Log model, tokens, tool names and estimated cost per turn, without tool arguments or tool output. The settings usage endpoint never returns conversation text. Web and API share one pre-call, property-local monthly cap and one property lock.
- The 90-day purge clears message text, replies, and request fingerprints without removing usage or replay markers. History and prompt reads exclude old text even before the scheduled batch runs.
- Handover alerts use Roommah's property notification channel and link to the staff inbox.

## Ported from estatell

| estatell feature                    | Roommah file                                              | Change                                                                                          |
| ----------------------------------- | --------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| AI message endpoint and connections | `MessageController`, `AiConnection`, `RotateAiConnection` | One active connection per property; opaque server thread IDs; optional bounded idempotency key. |
| `AiMonthlyCap`, `AiTurnCost`, usage | `AiUsage`, `SendChatMessage`                              | Fixed priced model; exact integer USD micros; shared lock; no provider call at or over cap.     |
| `PurgeAiMessageText`                | `PurgeChatText`, `PurgeAssistantTextCommand`              | Local encrypted turn text, not provider conversations; clear at age 90 days.                    |

## Left out

No external contact directory or phone-number mapping. External clients own that mapping. No SDK conversation tables, because the assistant uses encrypted Roommah turns and disables provider response storage.

## Fixed while porting

The model cannot choose another provider or model to bypass the pricing schedule. A replay with a different request body or one whose text has expired fails with 409. Tests cover token/property mismatch, revocation, replay, overlapping requests, the cap before the next model call and the exact purge boundary.

## Behavior changes

The estimate uses one priced OpenAI model. The default property cap is USD 10 per local calendar month. The cap stops the next call once estimated spend reaches it; the last allowed turn can cross the threshold. Provider costs from another application, or usage not reported on a failed provider call, are not included. Guests can still request the front desk when chat has reached its cap.

## Frontend contract

| Method and path                                                    | Route                               | Access and contract                                                                                                                                                                                                           |
| ------------------------------------------------------------------ | ----------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| POST `/api/ai/v1/properties/{property}/messages`                   | `api.ai.v1.messages.store`          | Property `ai:chat` bearer token. Send `message` (1–2,000 characters), optional `thread_id` (UUID), optional `handover` (boolean), optional `Idempotency-Key` header. Reply `{thread_id, reply, escalated}`.                   |
| GET/PUT `/p/{property}/settings/ai-assistant`                      | `ai-assistant.settings.show/update` | `settings.manage`. GET returns feature state, allowed scopes, key configured flag, cap and current month spend. PUT accepts `scope`, `enabled`, `monthly_cap_micros` (0–1,000,000,000) and optional replacement `openai_key`. |
| GET `/p/{property}/settings/ai-assistant/usage`                    | `ai-assistant.settings.usage`       | `settings.manage`. Paginated text-free turn metadata.                                                                                                                                                                         |
| GET/PUT `/admin/properties/{property}/ai-assistant`                | `ai-assistant.admin.show/settings`  | Two-factor platform admin. PUT accepts `active`, `scope`, `allowed`.                                                                                                                                                          |
| POST/DELETE `/admin/properties/{property}/ai-assistant/connection` | `ai-assistant.admin.connection`     | Two-factor platform admin. POST `{name}` (1–80 characters) rotates the connector and returns `{token}` once; DELETE revokes it.                                                                                               |

Browser chat turns also return `outcome`: `answered`, `escalated`, `failed`, or `cap_reached`. Use the browser thread ID for web chat and a separate API thread ID for integrations.

## Results

Pint and PHPStan passed. Parallel assistant tests: 28 passed, 155 assertions. Notifications and architecture: 51 passed, 447 assertions. Tests used only SDK fakes and isolated PostgreSQL.

## Open

Owner wires frontend and microsite contracts and checks provider model availability, current tariff and privacy terms before enabling chat. `store: false` disables OpenAI response storage; it does not assert zero-retention terms. No live provider, TTLock or Curlec calls. An independent phase audit is next.

## Audit

Verdict: PASS, after two small fixes made during the audit.

- Chat lock: a guest whose property already had a reply in progress got an instant "busy" refusal. Now the request waits up to 20 seconds for the property lock, then refuses with `ai_chat_busy`. Test: `AiMessageApiTest` waits for the lock.
- Settings: enabling a scope that the platform admin has not allowed answered 204 and changed nothing. Now it answers 422 `ai_scope_not_allowed` and saves nothing. Test: `AiMessageApiTest` hotel settings.

Both tests fail without the fix. Checked: Pint, PHPStan, the AiAssistant, Notifications, BookingEngine, SelfCheckIn and Arch tests, `composer audit`, the cut-list grep, and no `resources/js` or `resources/css` changes. Bad ids, a list as text, and `99999999999999999999` or `1e99999999` as input answer 404 or 422, never 500.

Not checked: live OpenAI calls, the provider's current model and tariff, or its zero-retention terms. These are owner work before chat is enabled.
