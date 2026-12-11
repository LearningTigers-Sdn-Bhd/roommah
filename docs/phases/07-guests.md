# Phase 07: Guests

Guest profiles, identity documents and privacy.

## Read

- estatell `docs/11-guests/01` to `04`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Guests`, `Services/Guests` (without the MyKad reader)
- `Services/Reservations/UnitNationality`, only when phase 08 needs it

## Tables

`guests`, `guest_identity_documents`, `guest_notes`, `guest_tag`, `tags`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice                | Build                                                                                         |
| --- | -------------------- | --------------------------------------------------------------------------------------------- |
| 1   | Profiles             | Create, edit, notes, tags, VIP, blacklist, search.                                            |
| 2   | Identity documents   | Encrypted number, HMAC column for exact search, private scan, access log, purge by retention. |
| 3   | Matching and merging | Suggest duplicates and merge, keeping history.                                                |
| 4   | Privacy              | Anonymize on request. Keep what the law requires on folios.                                   |

## Watch out

- Use a separate key for the HMAC (`GUEST_INDEX_KEY`), not `APP_KEY`, or rotating the app key breaks search.
- Show the document number masked. A full view needs the permission and is logged.
- Scans are streamed through a route that checks permission. There is no public URL.
- Matching on email alone joins strangers. Ask staff when unsure.

## Must be tested

- No document number in plain text in the database, logs or activity log
- Scan: another property answers 404, no permission answers 403
- Merging moves every reference

## Done when

Staff can find, merge and anonymize guests, and document access is logged.
