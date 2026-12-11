# Phase 05 slice 2: rooms, groups, beds and bulk create

## Built

- `room_groups`: name, position, timestamps. Unique on `(property_id, lower(name))`, a CHECK for a trimmed non-empty name, and a composite unique `(id, property_id)` so rooms can point at a group of the same property.
- `rooms`: property, type, optional group, free-text number (30), optional print label (12), position and archive. A partial unique index allows one active number per property, case-insensitive; archived rooms free their number. Composite foreign keys refuse a room type or group from another property. Deleting a group clears `room_group_id` on its archived rooms and keeps them.
- Create, rename, reorder and delete room groups. A group with active rooms is refused. Reordering takes exactly the property's groups.
- Create, edit, archive, restore and reorder rooms. New and restored rooms go last; reordering takes exactly the active rooms. An archived room refuses edits, and a restore is refused while another active room uses the number.
- The sell unit of a room type is now locked once the type has any room, archived ones included. Checked in the form and in `UpdateRoomType` under the room type lock.
- Shared lock order for every write: property, room types by id, rooms by id, beds by id.
- Room generator: a typed list (`202-216, 218-234, Villa 3`) or a block of floors (`101` to `308`). One active room type per run, at most 200 rooms, all or nothing. New numbers are added after the last position; floors find or create one group per floor.
- The list parser counts the rooms before expanding, keeps zero padding and prefixes, and refuses backwards ranges, mixed prefixes, repeated labels and over-long parts.
- A preview route lists the numbers and marks those already taken by an active room, without writing.
- Bulk change type and bulk archive for up to 200 rooms. Each room is checked on its own, so the good ones save and the refused ones are listed, three by name and then "and N more.". A room already of the target type is skipped silently.
- `beds`: label (30), position and archive, unique per room among active beds ignoring case, a CHECK for a trimmed non-empty label. No `property_id`; a bed reaches its property through its room.
- Create, rename, archive, restore and generate beds for a dorm room. Generate takes 1 to 50 per room and an optional prefix of at most 10 characters. The default label is the room's letter (A1, A2, B1, AA1 after Z), and numbers continue after the highest active label with that prefix.
- A room with any bed, archived ones included, cannot move into a room type that sells rooms. Checked in the form, in `UpdateRoom` and in bulk change type.
- Every bed route answers 404 while the property's `BedRoomTypes` feature is off.
- The rooms page now also sends the property's beds, each dorm room's default letter, and the generator limits.

## Ported from estatell

| estatell file                                                                       | Roommah file                                                            | Change                                                                                                                                                       |
| ----------------------------------------------------------------------------------- | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `Actions/Rooms/{Create,Update,Archive,Restore,Reorder}RoomGroup.php`                | `app/Actions/Rooms/`                                                    | `final`, `ActionRefused`, property-row lock, duplicate unique error becomes a refusal, activity logs set `property_id`                                        |
| `Actions/Rooms/{Create,Update,Archive,Restore,Reorder}Room.php`                     | `app/Actions/Rooms/`                                                    | Same, plus composite foreign keys, archived-room edit refusal, restore reuses the number rule, shared `LockRoomType`                                         |
| `Actions/Rooms/GenerateRooms.php`                                                   | `app/Actions/Rooms/GenerateRooms.php`                                   | `final`, all-or-nothing conflicts throw `ActionRefused`, one activity log with `property_id`, floor groups found or created under the property lock           |
| `Actions/Rooms/ChangeRoomsType.php`, `ArchiveRooms.php`                             | `app/Actions/Rooms/`                                                    | One active type per request, each room in its own transaction, refusals listed without a `false` return, shorter bulk refusal messages                        |
| `Services/Rooms/RoomNumberGenerator.php`                                            | `app/Services/Rooms/RoomNumberGenerator.php`                            | Range mode and prefix/suffix dropped (the list covers them), list size counted before expanding                                                             |
| `Services/Rooms/RoomNumberAvailability.php`                                         | `app/Services/Rooms/RoomNumberAvailability.php`                         | `final`, same case-insensitive active-room lookup                                                                                                            |
| `Services/Rooms/BedLabelGenerator.php`, `BedRoomLetters.php`                        | `app/Services/Rooms/`                                                   | `final`, `readonly` dependency, same letter and next-number rules                                                                                             |
| `Services/Rooms/RoomTypeChangeGuard.php`                                            | `app/Services/Rooms/RoomTypeChangeGuard.php`                            | Only the beds guard; the stays guard needs reservations                                                                                                      |
| `Actions/Rooms/{Create,Update,Archive,Restore,Generate}Beds.php`                    | `app/Actions/Rooms/`                                                    | `ActionRefused` instead of `false`, property and room locks, activity logs with `property_id`, no bed status (housekeeping is phase 12)                      |
| `Http/Requests/Rooms/GenerateRoomsRequest.php`                                      | `app/Http/Requests/Rooms/GenerateRoomsRequest.php`                      | `list` and `floors` only, `list` errors surface on the field, size checked before generating                                                                 |
| `Http/Requests/Rooms/{BulkRooms,ChangeRoomsType,GenerateBeds,Bed}Request.php`       | `app/Http/Requests/Rooms/`                                              | `list` rules, property scoping, one bulk type per request, foreign room ids answer 404 in the request                                                         |
| `Http/Middleware/EnsureBedsAreActive.php`                                           | `app/Http/Middleware/EnsureBedsAreActive.php`                           | Same 404 rule, registered as the `beds` alias                                                                                                                |
| `Models/{Room,RoomGroup,Bed}.php`                                                   | `app/Models/Rooms/`                                                     | `#[Fillable]`, strict casts, `final`, scopes, no business logic                                                                                              |
| `Data/Rooms/{GeneratedRoomData,RoomBulkResultData,BedData}.php`                     | `app/Data/Rooms/`                                                       | `final`, snake_case fields to match the rest of Roommah                                                                                                      |
| `Services/Property/PropertyToday.php` in `ArchiveBed`                               | Not ported                                                              | Bed blocks arrive with room blocks; no open block is closed here                                                                                             |

## Left out

- Availability, rates, room blocks, room status, housekeeping, reservations and onboarding. They belong to later slices and phases.
- `AssignRoomTypeRooms`: the room type Rooms tab is not in this slice.
- The Map tab and its multi-type `changes` payload. Bulk change type saves one active type per request; the list tab needs no more.
- estatell's range mode and its prefix/suffix fields. The list covers both, so there is one generator form fewer.
- `RoomNumberRanges`, which joins saved numbers back into ranges. The frontend shows the stored numbers.
- Bed status rows. Housekeeping owns them in phase 12.
- The stay guard in `RoomTypeChangeGuard` and the "room has booked stays" guard. They need reservations; see Open.

## Fixed while porting

| ID or new | Problem                                                                                                       | Fix                                                                                                                                            | Test                                                             |
| --------- | ------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| NEW-1     | estatell Actions return `false` for expected refusals, so callers guess the message.                          | Every refusal throws `ActionRefused` with the problem and the next step.                                                                        | `RoomTest`, `RoomGroupTest`, `BedTest`, `GenerateRoomsTest`      |
| NEW-2     | A room could point at a room type or group of another property; the foreign key only checked the id.           | Composite foreign keys `(room_type_id, property_id)` and `(room_group_id, property_id)` plus form checks.                                       | `RoomTest` database tests, `RoomGroupTest`                        |
| NEW-3     | A room type could change its sell unit after rooms existed.                                                    | `sell_unit` is locked once the type has any room, archived included, in the form and under the room type lock in `UpdateRoomType`.              | `RoomTest`                                                        |
| NEW-4     | Bulk type change and archive stop at the first refusal or write partly without a summary.                       | Each room is checked on its own; refusals are collected, three named and the rest counted.                                                     | `BulkRoomsTest`                                                   |
| NEW-5     | A huge list such as `1-999999` could be expanded before the limit was checked.                                  | The list parser counts the run size from the bounds before building any number; over 200 is refused.                                            | `RoomNumberGeneratorTest` (memory delta), `GenerateRoomsTest`     |
| NEW-6     | estatell bulk change type reads room ids without checking they belong to the property first.                    | `BulkRoomsRequest::rooms()` answers 404 when any id is outside the property, before any Action runs.                                            | `BulkRoomsTest`, `BedTest`                                        |
| NEW-7     | A room with beds could be moved into a type sold by room, leaving a dorm room in a private type.                | `RoomTypeChangeGuard` refuses it in `UpdateRoom` and bulk change type; the room form shows a field error.                                       | `BedTest`                                                         |
| NEW-8     | Archive/restore and bulk room writes could race with an edit of the same room.                                  | Property, room type, room and bed rows are locked in one documented order.                                                                      | Code review; concurrency not run                                  |
| NEW-9     | The test suite reached PHP's 128 MB default as the phase grew, failing an unrelated photo test.                 | `phpunit.xml` sets `memory_limit` to 512 MB for the suite.                                                                                      | full suite                                                        |

## Behavior changes

- Bulk change type accepts one target type per request instead of estatell's list of changes. The Map tab can send several requests when it is built.
- Generate rooms has two modes, `list` and `floors`; estatell's range mode and prefix/suffix inputs are gone.
- Room and group reorder refusals, archive/restore refusals and bulk refusals all arrive as an error or info toast through `ActionRefused`, not as a silent boolean.
- A bed route is a 404 when `BedRoomTypes` is off, even for a staff member without `rooms.manage`; the feature check runs before the permission check.
- The rooms page sends `beds`, `bedPrefixes`, `generateLimit` and `bedLimit` in addition to the five props the slice named, because the bed and generator panels need them.
- Deleting a room group sets only `room_group_id` to null on its archived rooms; the rows stay and keep their numbers.

## Frontend contract

Rooms page: `auth`, `property.access`, `scopeBindings()`.

| Method and URL                                          | Route name                 | Page component      | Props                                                                                                                                                                                                                                                                                                            | Permission   |
| ------------------------------------------------------- | -------------------------- | ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------ |
| `GET /p/{property:code}/settings/rooms`                 | `rooms.rooms.index`        | `rooms/rooms/index` | `rooms` (`RoomData[]`), `groups` (`RoomGroupData[]`), `roomTypes` (`RoomTypeData[]`), `beds` (`BedData[]`), `bedPrefixes` (`{ [roomId: number]: string }`), `generateLimit` (int, 200), `bedLimit` (int, 50), `canManage` (bool), `bedsOn` (bool)                                                                  | `rooms.view` |

Data shapes:

```text
RoomData         id, number, print_label, room_type_id, room_group_id, archived
RoomGroupData    id, name
RoomTypeData     id, name, print_label, description, sell_unit, max_adults, max_children,
                 base_occupancy, smoking_allowed, pets_allowed, position, archived
BedData          id, room_id, label, archived
GeneratedRoomData number, group, taken
```

Rooms routes: `auth`, `property.access`, `scopeBindings()`, `can:rooms.manage` except the page.

| Method and URL                                  | Route name                      | Response                                                              |
| ----------------------------------------------- | ------------------------------- | --------------------------------------------------------------------- |
| `POST /`                                        | `rooms.rooms.store`             | Redirect back (fallback the page) with a success toast                 |
| `POST /generate/preview`                        | `rooms.rooms.generate.preview`  | JSON `{ rooms: GeneratedRoomData[] }`; writes nothing                  |
| `POST /generate`                                | `rooms.rooms.generate`          | Redirect back with a success toast or the taken-number error           |
| `POST /change-type`                             | `rooms.rooms.change-type`       | Redirect back with a count toast and the refusals                      |
| `POST /archive-many`                            | `rooms.rooms.archive-many`      | Redirect back with a count toast and the refusals                      |
| `PUT /order`                                    | `rooms.rooms.reorder`           | Redirect to the page with a success toast or a stale-list error        |
| `PUT /{room}`                                   | `rooms.rooms.update`            | Redirect back with a success toast                                     |
| `POST /{room}/archive`                          | `rooms.rooms.archive`           | Redirect back with a success toast                                     |
| `POST /{room}/restore`                          | `rooms.rooms.restore`           | Redirect back with a success toast                                     |

Room groups routes: `auth`, `property.access`, `scopeBindings()`, `can:rooms.manage`.

| Method and URL                                            | Route name                       | Response                                                       |
| --------------------------------------------------------- | -------------------------------- | -------------------------------------------------------------- |
| `POST /p/{property:code}/settings/room-groups`            | `rooms.room-groups.store`        | Redirect back with a success toast                              |
| `PUT /p/{property:code}/settings/room-groups/order`       | `rooms.room-groups.reorder`      | Redirect back with a success toast or a stale-list error        |
| `PUT /p/{property:code}/settings/room-groups/{roomGroup}` | `rooms.room-groups.update`       | Redirect back with a success toast                              |
| `DELETE /p/{property:code}/settings/room-groups/{roomGroup}` | `rooms.room-groups.destroy`   | Redirect back with a success toast                              |

Bed routes: `auth`, `property.access`, `beds`, `can:rooms.manage`, `scopeBindings()`.

| Method and URL                                          | Route name                 | Response                                                     |
| ------------------------------------------------------- | -------------------------- | ------------------------------------------------------------ |
| `POST /p/{property:code}/settings/rooms/beds/generate`  | `rooms.rooms.beds.generate`| Redirect back with a count toast, or "No beds added."        |
| `POST /p/{property:code}/settings/rooms/{room}/beds`    | `rooms.rooms.beds.store`   | Redirect back with a success toast                           |
| `PUT /p/{property:code}/settings/rooms/{room}/beds/{bed}` | `rooms.rooms.beds.update`| Redirect back with the new label in the toast                |
| `POST /p/{property:code}/settings/rooms/{room}/beds/{bed}/archive` | `rooms.rooms.beds.archive` | Redirect back with a success toast                |
| `POST /p/{property:code}/settings/rooms/{room}/beds/{bed}/restore` | `rooms.rooms.beds.restore` | Redirect back with a success toast                |

Form rules:

| Form route                    | Fields and rules                                                                                                                                                                                                                                                                                                             | On success                                                              | On refusal                                                                                                          |
| ----------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Room create/update            | `number` required, trimmed, ≤30, unique among the property's active rooms ignoring case; `print_label` optional, ≤12, stored upper case; `room_type_id` required int, an active type of the property unless the room already has it; `room_group_id` optional int of the property | Redirect back with "Room N created/saved."; no-change saves log nothing | Field errors. An archived room edit, a raced duplicate number or a move to a room-selling type with beds answers with an error toast. |
| Room reorder                  | `order` present list of distinct ints, exactly the active rooms                                                                                                                                                                                                                                                               | Redirect to the page; the same order writes nothing                     | Error toast: the list changed, reload.                                                                              |
| Room generator (list)         | `mode` `list`; `room_type_id` required active type; `room_group_id` optional; `list` required string ≤2000. Ranges `101-110`, `G1-G4`, `G1-4`, `01-08`; labels like `Villa 3`. Backwards ranges, mixed prefixes, repeated numbers, >30-character numbers, >6-digit range ends and >200 rooms are field errors. | Redirect back with "N rooms created."                                   | Field error on `list`, or the taken-number error toast when numbers were taken meanwhile.                             |
| Room generator (floors)       | `mode` `floors`; `floor_from`/`floor_to` ints 1–99, `room_from`/`room_to` digit strings 1–4 long; last ≥ first; at most 200 rooms                                                                                                                                                                                              | Same, and "Floor N" groups found or created                            | Field errors on the relevant field, or the taken-number error toast.                                                |
| Generate preview              | Same fields as the generator                                                                                                                                                                                                                                                                                                 | JSON list with `taken` marks; writes nothing                            | Field errors.                                                                                                       |
| Bulk change type              | `room_type_id` required active type of the property; `room_ids` required list of 1–200 distinct ints; every id must be a room of the property (otherwise 404)                                                                                                                                                                 | Redirect back; count toast plus up to 3 refusals and "and N more."      | A room already of the type is skipped silently; archived rooms and rooms with beds moving to a room-selling type are listed. |
| Bulk archive                  | `room_ids` required list of 1–200 distinct ints of the property                                                                                                                                                                                                                                                               | Redirect back; count toast plus the refusals                           | Already archived rooms are listed; the others archive.                                                              |
| Room group create/update      | `name` required, trimmed, ≤100, unique per property ignoring case                                                                                                                                                                                                                                                             | Redirect back with the new name in the toast; no-change logs nothing    | Field error; a raced duplicate answers with an error toast.                                                         |
| Room group reorder            | `order` present list of distinct ints, exactly the property's groups                                                                                                                                                                                                                                                          | Redirect back                                                            | Error toast: the list changed, reload.                                                                              |
| Bed create/update             | `label` required, trimmed, ≤30, unique among the room's active beds ignoring case                                                                                                                                                                                                                                             | Redirect back; the toast names the new label; no-change logs nothing    | Field errors. An archived bed edit answers with an error toast.                                                     |
| Bed generate                  | `count` required int 1–50; `prefix` optional string ≤10; `room_ids` optional list of ≤200 distinct active dorm room ids of the property. Without `room_ids`, every active dorm room without an active bed.                                                                                                                    | Redirect back with "N bed(s) added."                                    | Field errors; "No beds added. Every dorm room already has beds." when nothing was targeted.                          |
| Bed archive/restore           | none                                                                                                                                                                                                                                                                                                                          | Redirect back with a success toast                                      | Restore is refused when the label is taken or the room is archived; archive twice is refused.                        |

Ids in the URL (`room`, `roomGroup`, `roomType`, `bed`, `photo`) accept digits only. Text or a number longer than 18 digits answers 404. Every bed URL answers 404 while `BedRoomTypes` is off.

## Results

```text
npm run check:fix
pass: Formatting completed for checked files (1.0s)
pass: Found no warnings or lint errors in 64 files

vendor/bin/pint --dirty --format agent
pass

vendor/bin/phpstan analyse --memory-limit=1G
pass, 0 errors

php artisan test --compact
pass: 554 tests, 3262 assertions

composer audit
No security vulnerability advisories found.
```

CI on `main` passed for `feat(rooms): add rooms and room groups` and `feat(rooms): generate rooms and bulk-edit them`, and the latest run was checked before each push. The beds commit was pushed with this report; its run was awaited after the push.

## Open

- The "room has booked stays" guard needs reservations. Add `RoomAssignedNights` or an equivalent check to `RoomTypeChangeGuard` in phase 09, and call it from `UpdateRoom` and `ChangeRoomsType`.
- A day-use block guard needs `unit_day_uses`; add it with the blocks in slice 3 or the reservations phase.
- The Map tab and its multi-type bulk change were not built. The backend accepts one target type per `change-types` request.
- Bed status rows and the housekeeping bed board are phase 12.
- The frontend pages are not built. `rooms/rooms/index` is the component the backend expects.
- `resources/js/types/generated.d.ts` was not regenerated. Run `php artisan typescript:transform` when the pages are built.
- The owner must run `php artisan migrate` on a real database; no dev database was touched.
