# Phase 22 slice 1: Agent and tools

## Built

- Installed `laravel/ai` 1.6.0. The assistant uses OpenAI on the property's encrypted key, with no shared-key fallback and `store: false`. No chat history is persisted in this slice.
- Added a default-off property feature and `Concierge`, `StayDetails` and `RoomQuotes` scopes. A scope needs both `allowed` and `enabled` on that property. Missing settings deny access.
- Lobby and stay share read-only property facts and optional indicative pricing. Only a verified stay can read its own dates, status, room type and unit balance. Every tool checks its context again; model arguments cannot select a property, stay or grant.
- Pricing uses the existing booking engine, returns only available private-room offers, and shows exact online and pay-at-property amounts for the local guest rate. It holds nothing and makes no booking or ledger change.

## Ported from estatell

| estatell file                                                | Roommah file                                                                                | Change                                                                                                |
| ------------------------------------------------------------ | ------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| `app/Ai/Agents/PropertyAssistant.php`                        | `app/Ai/Agents/PropertyAssistant.php`                                                       | Stateless agent; bounded SDK turns; no SDK conversation storage.                                      |
| `app/Services/AiAssistant/AiKeyProvider.php`, `AiScopes.php` | `app/Integrations/OpenAi/AiKeyProvider.php`, `app/Services/AiAssistant/AssistantAccess.php` | Separate encrypted key record; fresh property scopes and existing SelfCheckIn grant checks.           |
| `app/Ai/Tools/PropertyFacts.php`                             | `app/Ai/Tools/PropertyFacts.php`                                                            | Explicit guest-facing fields; only active FAQs, topics and approved nearby places. No Wi-Fi settings. |
| `app/Ai/Tools/ReadMyStay.php`                                | `app/Ai/Tools/ReadMyStay.php`                                                               | Redeemed grant plus bound stay; existing unit bill restrictions; smaller payload.                     |
| `app/Ai/Tools/CheckRoomsAndPrices.php`                       | `app/Ai/Tools/CheckRoomsAndPrices.php`                                                      | Uses Roommah's online price service; no quote-link state or writes.                                   |

## Left out

- Guest chat, settings routes, handover and inbox belong to later slices. No staff or API chat, conversation tables, quote links, usage log, cap or purge in this slice.
- No write tools for guest requests, handover, bookings, money or door access. No live provider eval.

## Fixed while porting

| ID or new | Problem                                                                                 | Fix                                                                                                                     | Test                                                                                                          |
| --------- | --------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| SEC-20    | Source stay tool trusts its stored thread relation.                                     | Recheck the redeemed grant and bound stay for each tool call. Reject model-supplied IDs, even within the same property. | Fake prompt asks for another guest's data; mismatched, expired and revoked grants.                            |
| New       | Booking offer query trusted the rate-plan room-type pivot to stay in the same property. | Filter room types by property before availability or pricing reads.                                                     | Quote still returns only the local offer when a foreign room type is attached.                                |
| New       | Source stay response includes booking reference and room number.                        | Allowlist stay facts and balance. Never query a door PIN or send Wi-Fi credentials.                                     | Exact stay-tool payload with an active PIN in the fixture; lobby property facts with a stored Wi-Fi password. |

## Behavior changes

- The assistant does not receive guest names, booking references, room numbers, door PINs, Wi-Fi credentials or itemized ledger entries. It directs guests to the stay page or front desk instead.
- Price searches cover at most 30 nights and do not return dorm beds or guarantee a rate. Checkout still determines the final total.

## Frontend contract

No new routes, page props or forms. For stay chat, build `AssistantContext::stay()` from the route-bound property and the stay and grant returned by `RequireStayAccess`. Never use request-supplied IDs. For lobby chat, use `AssistantContext::lobby()` with the route-bound property. No existing SelfCheckIn code changed.

## Results

```text
Pint (--dirty --format agent): passed
PHPStan (--memory-limit=1G): passed, 0 errors
Pest (parallel, AiAssistant): 18 passed, 40 assertions
Pest (BookingSearchTest, BookingHoldTest and Arch): 25 passed, 155 assertions
composer audit: No security vulnerability advisories found.
```

Pest bootstrap queried `SELECT current_database()` before migrations and confirmed `roommah_ai_test`. Both new migrations rolled back and reapplied on that empty isolated database; table absence and presence checked in PostgreSQL. Rolling back after setup would remove AI keys and scopes. The cut-list scan returned two existing matches on the base: the import filter and its regression fixture. No new matches.

## Open

- Local branch `feat/ai-assistant`, based on `8cab04edfcac0b0e9cdb0a142645a09e6588f774`. Worktree: `~/.codex/worktrees/roommah-ai/roommah`. No push or PR CI. The handoff lives in the slice commit; use its SHA as the review head.
- Shared files: `composer.json`, `composer.lock`, `docs/security.md` and `app/Services/BookingEngine/BookingOffers.php`. No overlap with the inspected phase 19 and 20 branch changes in those files. Phase 19 touches `PropertySetting`; this slice does not.
- The SDK sends `store: false`; that does not assert the property's OpenAI account has zero-retention terms. The owner must review provider privacy terms before exposing chat. No live provider, TTLock or Curlec checks were run.
- Auditor: review this slice before chat work starts.
