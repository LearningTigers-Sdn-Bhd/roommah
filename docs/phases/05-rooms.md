# Phase 05: Rooms

Room types, rooms, beds and blocks.

## Read

- estatell `docs/05-rooms/01` to `04`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Rooms`, `Services/Rooms`
- Amenity Actions in `Actions/Property` and `Actions/Platform`
- `AmenitySeeder`

## Tables

`room_types`, `rooms`, `room_groups`, `beds`, `bed_statuses`, `room_statuses`, `room_blocks`, `amenities`, `amenity_categories`, `room_type_amenities`, `property_amenities`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice               | Build                                                                    |
| --- | ------------------- | ------------------------------------------------------------------------ |
| 1   | Room types          | Create, edit, archive, reorder, photos, amenities, occupancy, sell unit. |
| 2   | Rooms, groups, beds | Bulk create, group, archive. Beds behind `BedRoomTypes`.                 |
| 3   | Blocks and status   | Out of order and owner blocks with dates. Status changes keep a history. |

## Watch out

- The cleaning status belongs to Housekeeping (phase 12). Create the table here, the board there.
- Photos are public, so strip location data from them.
- The check that a block does not cover a booked night needs reservations. Add it in phase 09.

## Must be tested

- Two rooms cannot share a number in one property
- Overlapping blocks are refused by the database too

## Done when

A property can describe all its rooms and block one.
