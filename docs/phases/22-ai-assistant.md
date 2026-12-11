# Phase 22: AI assistant

A chat that answers guests and quotes rooms.

## Read

- estatell `docs/35-ai-assistant/01` to `06`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `app/Ai`, `Actions/AiAssistant`, `Services/AiAssistant`
- `Http/Controllers/AiAssistant`, `Http/Controllers/Api/Ai`

## Tables

`ai_connections`, `ai_contacts`, `ai_threads`, `ai_turns`, `ai_turn_tools`, `agent_conversations`, `agent_conversation_messages`, `property_ai_scopes`, `concierge_quotes`, `concierge_quote_children`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice           | Build                                                             |
| --- | --------------- | ----------------------------------------------------------------- |
| 1   | Agent and tools | Official `laravel/ai`, property key, read-only tools, scopes.     |
| 2   | Chat            | On the stay page and lobby, hand over to staff, inbox.            |
| 3   | Quotes          | A quote link the guest can book.                                  |
| 4   | API and cost    | Message API, usage log, monthly cap, purge of text after 90 days. |

## Watch out

- Guest text is untrusted. A tool checks property and stay itself, and never believes the model.
- Tools do not write money, change a booking or reveal a door PIN.
- The model gets the least personal data possible. Provider storage is off.
- A cap stops a run of costs.
- Tests use fakes. Never call the real provider in CI.

## Must be tested

- A prompt asking for another guest's data gets nothing, because the tool refuses
- Over the cap: a polite refusal and no call
- Purge removes the text

## Done when

A guest can ask, get a quote and reach a person.
