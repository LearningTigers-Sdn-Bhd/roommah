# Phase 11: Front desk

The daily screen: who arrives, who leaves, which room.

## Read

- estatell `docs/18-front-desk/01` to `07`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/FrontDesk`, `Services/FrontDesk`
- `Services/StayView`, `Services/Dashboard`
- `Http/Controllers/FrontDesk`, `DashboardController`

## Tables

`timeline_settings`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice           | Build                                                                  |
| --- | --------------- | ---------------------------------------------------------------------- |
| 1   | Check-in        | Assign room and bed, auto-assign, collect, check in, undo.             |
| 2   | Check-out       | Settle, check out, early, overdue, refund, undo, email.                |
| 3   | Change the stay | Extend, shorten, move room, cancel with fee and refund, no-show, undo. |
| 4   | Group check-out | Several rooms with one payment.                                        |
| 5   | Stay view       | Timeline read and drag editing.                                        |
| 6   | Dashboard       | Tiles, to-do, alerts, performance.                                     |

## Watch out

- `CheckOutGroup`, `GroupCheckOutPreview`, `ChangeUnitDates` and `PerformanceSummary` are god files.
- A cancelled stay gives its room back at once. An undo must check that the room is still free.
- Money and status change together, or neither does.
- The stay view is heavy. Fixed query count.
- Leave out door lock, welcome message, boat and transfer calls. Dispatch the events they will listen to.
- Occupancy, ADR and RevPAR formulas are shared with reports. Write them once.

## Must be tested

- Every status change: allowed, refused, undone
- Undo check-out when the room is taken is refused
- A failed payment leaves the stay checked in
- Group check-out that fails in the middle changes nothing

## Done when

A whole day can be run from arrival to departure.
