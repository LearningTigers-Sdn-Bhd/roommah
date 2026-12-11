# Phase 12: Registration, housekeeping, guest requests

The paperwork and the cleaning around a stay.

## Read

- estatell `docs/16-registration/01` to `04`, `docs/19-housekeeping/01` to `04`, `docs/25-guest-requests/01`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Registration`, `Actions/Housekeeping`, `Actions/GuestRequests` and their Services

## Tables

`registration_cards`, `registration_card_fields`, `registration_card_terms`, `terms_documents`, `room_cleanings`, `guest_requests`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                 | Build                                                                |
| --- | --------------------- | -------------------------------------------------------------------- |
| 1   | Terms and card fields | Terms with versions and languages, which fields to ask.              |
| 2   | Signing               | Sign at the desk or by a link, snapshot what was signed, PDF, void.  |
| 3   | Housekeeping board    | Dirty, clean, inspected, assign, priority, times, print sheet, beds. |
| 4   | Guest requests        | Create, assign, resolve, times.                                      |

## Watch out

- A signed card is frozen. Later changes to terms do not change it.
- The signature arrives as base64. Check that it really is a PNG, limit its size before decoding, and store it as a private file.
- Links hold a random token, stored as a hash, with an expiry.
- Housekeepers must not see prices or guest contact details.

## Must be tested

- A changed signature, oversized image or expired link is refused
- Check-out makes the room dirty once
- Housekeeping role props contain no money or contact fields

## Done when

A guest can sign, and cleaners can work from the board.
