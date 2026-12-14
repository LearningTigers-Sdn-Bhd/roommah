# Phase 22 slice 3: Bookable quote links

## Built

Chat returns the price tool's server-generated offer cards separately from model text. Guests choose a card and request an expiring link. The booking microsite reads fresh checkout details using its existing server token, then submits its normal booking hold and payment requests. Nothing is held or paid when the link is made.

## Ported from estatell

| estatell feature                         | Roommah file                              | Change                                                                                                          |
| ---------------------------------------- | ----------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| `SendQuoteLink` / `CreateConciergeQuote` | `CreateConciergeQuote`, `ConciergeQuotes` | Guest requests the link; the model cannot call a write tool. Use the published microsite and existing checkout. |

## Left out

No separate quote payment transaction, no direct booking from chat, and no microsite frontend files. Guest details stay in the booking flow. No new price, tax or refund calculation.

## Fixed while porting

Only the intended property can read a quote. Foreign room/plan IDs are refused before issuance. Links expire after 30 minutes, are stored hashed, and require the server-side checkout token for redemption. A current stay session is still required for the stay issuance route.

## Behavior changes

Quote links prefill checkout rather than reserve stock or promise a price. Opening the link prices the selected room again, and booking hold pricing still checks live amounts with the guest's nationality.

## Frontend contract

| Method and path                                        | Route                             | Contract                                                                                                             |
| ------------------------------------------------------ | --------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| POST `/self-check-in/{property}/ai/quotes`             | `ai-assistant.lobby.quotes.store` | 201 `{url, expires_at}`                                                                                              |
| POST `/self-check-in/{property}/stay/ai/quotes`        | `ai-assistant.stay.quotes.store`  | Same, with existing stay session                                                                                     |
| GET `/api/booking/v1/properties/{code}/quotes/{token}` | `api.booking.v1.quotes.show`      | Microsite server token with `booking:checkout` only; `{arrival, departure, lines, total, currency, pay_at_property}` |

Chat POST adds nullable `offers` with `arrival`, `departure`, `adults`, `child_ages`, `rooms` and `note`. A room carries `room_type_id`, `rate_plan_id`, display labels and the exact amounts. POST one room's IDs plus the dates and party to issue a link. Use the returned URL on the configured microsite (`/{slug}/book?quote=…`). The microsite fetches the quote server-side, confirms details and uses its existing checkout. Treat an invalid, closed or expired link as unavailable. Repricing or unavailable inventory can change what checkout shows.

## Results

Pint passed. PHPStan passed with no errors. Parallel assistant tests: 22 passed, 92 assertions on isolated PostgreSQL. Quote test opens a link and creates a hold through the existing API without a real provider.

## Open

Owner wires the microsite and guest pages to the documented endpoints. Live gateway checks remain owner work.
