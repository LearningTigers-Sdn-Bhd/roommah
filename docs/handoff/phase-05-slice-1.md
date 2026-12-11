# Phase 05 slice 1: room types, photos and amenities

## Built

- `room_types` with name, print label, description, sell unit, occupancy, smoking and pets, position and archive, with CHECK constraints and a partial unique name index.
- Create, edit, archive, restore and reorder room types. Create, restore, archive and reorder lock the property row first; edit locks the room type row. Archiving frees the name, restoring puts the type last, and restoring is refused when an active type has that name.
- `rooms.view` and `rooms.manage` permissions. The Owner default role gets every permission and the Manager role gets both; an existing property's default roles gain them through `permissions:sync` without regaining permissions a property removed.
- `BedRoomTypes` Pennant feature, scoped to the property and off by default. A `bed` sell unit is refused while it is off, but a room type that already sells beds keeps it.
- Up to 10 room type photos (JPEG, PNG, WebP, 5 MB each) on the private media disk, uploaded, reordered and removed, shown through a `rooms.view` route. The first photo is the cover.
- Every stored photo is re-encoded with its EXIF rotation applied, so GPS location data is not kept. The same cleaning now applies to property photos.
- Images above 24 megapixels are refused from their header before decoding.
- Shared amenity list: `amenity_categories`, `amenities`, `room_type_amenities`, `property_amenities`, a seeder for the starting list, and switches on the room type page (`rooms.manage`) and the property amenities settings page (`settings.manage`).
- Platform admin amenity editor: add and rename amenities, add and rename categories, reorder both, retire and bring back amenities, delete empty categories.
- Room type photos and amenities are included on the room type edit page, so the owner builds one page with tabs.

## Ported from estatell

| estatell file                                                                       | Roommah file                                                                          | Change                                                                                                                         |
| ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| `Actions/Rooms/{Create,Update,Archive,Restore,Reorder}RoomType.php`                 | `app/Actions/Rooms/`                                                                  | `final`, `ActionRefused` instead of `return false`, property-row locks where required, duplicate unique error becomes a field error |
| `Actions/Rooms/{Upload,Remove,Reorder}RoomTypePhotos.php`                           | `app/Actions/Rooms/`                                                                  | Limit checked under the room type lock, foreign or archived photo refused with a message, private disk, sanitized uploads        |
| `Actions/Rooms/SetRoomTypeAmenity.php`                                              | `app/Actions/Rooms/SetRoomTypeAmenity.php`                                            | `ActionRefused` refusals, room type row locked, property id in the activity log                                                 |
| `Actions/BookingEngine/{Create,Update}Amenity.php`, `{Create,Update,Delete}AmenityCategory.php`, `Reorder*`, `SetAmenityActive.php` | `app/Actions/Platform/`     | `final`, `ActionRefused` refusals, duplicate name is a field error, activity logs have no property                              |
| `Actions/BookingEngine/SetPropertyAmenity.php`                                      | `app/Actions/Property/SetPropertyAmenity.php`                                         | `ActionRefused` refusals, property row locked, no-op writes nothing                                                             |
| `Models/RoomType.php`, `Models/Amenity.php`, `Models/AmenityCategory.php`           | `app/Models/Rooms/`, `app/Models/Platform/`                                           | Grouped by module, `#[Fillable]`, strict casts, `final`, media on the private disk                                              |
| `Enums/SellUnit.php`, `Enums/AmenityType.php`, `Features/BedRoomTypes.php`         | `app/Enums/Rooms/`, `app/Enums/Platform/`, `app/Features/`                             | Same cases and labels, grouped by module                                                                                        |
| `Database/Seeders/AmenitySeeder.php`, `database/seeders/data/amenities.json`        | `database/seeders/AmenitySeeder.php`, `database/seeders/data/amenities.json`          | Case-insensitive matching, called from `DatabaseSeeder`                                                                         |
| `Services/Property/PropertyMediaValidator.php` (Roommah)                            | Same file                                                                             | Added the 24-megapixel guard                                                                                                    |

## Left out

- Prices, rate plan links, rooms, room groups, beds, terms and letter documents, channel guards, concierge and colours. Prices and rate plans arrive in later phases; the rest in slices 2 and 3.
- Locking `sell_unit` once a room type has rooms needs the `rooms` table. This is deferred to slice 2.
- Photo conversions (`thumb`, `web`) and the public photo disk. The booking engine will publish public copies; staff photos are private until then.
- OTA archive guards and future-reservation guards. They need the channels and reservations modules.
- `terms_document_id` and `letter_document_id` columns and their form fields.
- The six guest detail columns on `property_amenities`; they come with the booking engine.

## Fixed while porting

| ID or new | Problem                                                                                                                       | Fix                                                                                                                             | Test                                              |
| --------- | ----------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------- |
| NEW-1     | estatell Actions return `false` for expected refusals, so the caller has to guess the message.                                 | Every refusal throws `ActionRefused` with the problem and the next step; the standard web/API renderer shows it.                | `RoomTypeTest.php`, `RoomTypePhotoTest.php`, `AmenityTest.php` |
| NEW-2     | Photos only kept the camera's EXIF data, including GPS.                                                                       | Re-encode each upload through `spatie/image` with the EXIF rotation applied; a real GPS JPEG is tested and has no GPS after upload. | `RoomTypePhotoTest.php`                           |
| NEW-3     | A tiny compressed image can decode into gigabytes of pixels.                                                                   | `PropertyMediaValidator` refuses above 24 megapixels from `getimagesize`, before decoding.                                       | `RoomTypePhotoTest.php`                           |
| NEW-4     | estatell matched amenity names case-sensitively in the database even though the app treated them as one name.                  | Partial unique indexes on `(type, lower(name))`; the seeder and Actions compare ignoring case.                                  | `AmenityTest.php`                                 |
| NEW-5     | An amenity could point at a category of the other type.                                                                        | Composite foreign key `(amenity_category_id, type)` to `amenity_categories (id, type)`; the request and Action also check it.   | `AmenityTest.php`, `AmenityAdminTest.php`         |
| NEW-6     | Two property relations had no caller.                                                                                          | Removed `documentSequences` and `documentPrefixHistories` from `Property`.                                                       | `FileSizeTest.php` (model stays under 300 lines)  |
| NEW-7     | `CatalogueRules::text` was the only guarded text helper and Rooms needed it too.                                               | Moved to `App\Support\Input::text`; every catalogue request uses it and the copy is gone.                                       | Catalogue suite                                   |

## Behavior changes

- Bed room types are refused with a field error while the property's `BedRoomTypes` feature is off. A type already selling beds still saves with `bed`.
- An archived room type refuses every edit, photo change and amenity change with an error toast, instead of a silent boolean.
- Restoring a room type whose name is now used by an active type refuses with a message instead of a database error.
- `permissions:sync` grants the new rooms permissions to existing Owner and Manager roles. It does not restore a permission a property removed.
- Property photos are now re-encoded on upload, so their camera metadata is gone. Visual output is otherwise unchanged.
- The property settings page for amenities is new (`property/settings/amenities`), with its own route.

## Frontend contract

Room type routes: `auth`, `property.access`, `scopeBindings()`. Every URL starts with `/p/{property:code}/settings/room-types`.

| Method and URL                          | Route name                        | Page component             | Props                                                                                                                                                                                                                                 | Permission     |
| --------------------------------------- | --------------------------------- | -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------- |
| `GET /`                                 | `rooms.room-types.index`          | `rooms/room-types/index`   | `roomTypes` (`RoomTypeData[]`), `sellUnits` (`{value,label,description}[]`), `bedsOn` (bool), `canManage` (bool)                                                                                                                       | `rooms.view`   |
| `GET /{roomType}`                       | `rooms.room-types.edit`           | `rooms/room-types/edit`    | `roomType` (`RoomTypeData`), `photos` (`RoomTypePhotoData[]`), `amenities` (`AmenityPickerData`), `photoLimit` (int, 10), `photoMaxKb` (int, 5120), `sellUnits`, `bedsOn`, `canManage`                                                 | `rooms.view`   |
| `POST /`                                | `rooms.room-types.store`          | -                          | Form below                                                                                                                                                                                                                             | `rooms.manage` |
| `PUT /{roomType}`                       | `rooms.room-types.update`         | -                          | Form below                                                                                                                                                                                                                             | `rooms.manage` |
| `PUT /order`                            | `rooms.room-types.reorder`        | -                          | `order`: list of int, exactly the active room type ids of the property                                                                                                                     | `rooms.manage` |
| `POST /{roomType}/archive`              | `rooms.room-types.archive`        | -                          | none                                                                                                                                                                                                                                    | `rooms.manage` |
| `POST /{roomType}/restore`              | `rooms.room-types.restore`        | -                          | none                                                                                                                                                                                                                                    | `rooms.manage` |
| `POST /{roomType}/photos`               | `rooms.room-types.photos.store`   | -                          | multipart `photos[]`: 1–10 files, JPEG/PNG/WebP, max 5120 KB each, max 24 megapixels, real image content                                                                                                                                | `rooms.manage` |
| `PUT /{roomType}/photos/order`          | `rooms.room-types.photos.reorder` | -                          | `order`: list of int, exactly this room type's photo ids                                                                                                                                                                                | `rooms.manage` |
| `DELETE /{roomType}/photos/{photo}`     | `rooms.room-types.photos.destroy` | -                          | none                                                                                                                                                                                                                                    | `rooms.manage` |
| `GET /{roomType}/photos/{photo}`        | `rooms.room-types.photos.show`    | -                          | binary image response, `Cache-Control: private`                                                                                                                                                                                         | `rooms.view`   |
| `PUT /{roomType}/amenities`             | `rooms.room-types.amenities.update` | -                        | `amenity_id`: required int; `active`: required bool                                                                                                                                                                                    | `rooms.manage` |

Property amenities routes: `auth`, `property.access`, `can:settings.manage`.

| Method and URL                     | Route name                         | Page component                 | Props                        | Permission        |
| ---------------------------------- | ---------------------------------- | ------------------------------ | ---------------------------- | ----------------- |
| `GET /p/{property:code}/settings/amenities` | `property.settings.amenities.index` | `property/settings/amenities` | `amenities` (`AmenityPickerData`) | `settings.manage` |
| `PUT /p/{property:code}/settings/amenities` | `property.settings.amenities.update` | -                            | `amenity_id`: required int; `active`: required bool | `settings.manage` |

Admin routes: `auth`, `can:admin`; every write also has `admin.2fa`.

| Method and URL                                   | Route name                          | Page component          | Props                                                                                                                       | Permission |
| ------------------------------------------------ | ----------------------------------- | ----------------------- | --------------------------------------------------------------------------------------------------------------------------- | ---------- |
| `GET /admin/amenities`                           | `admin.amenities.index`             | `admin/amenities/index` | `amenities` (`AmenityData[]`), `categories` (`AmenityCategoryData[]`), `typeOptions` (`{value,label}[]`)                    | `admin`    |
| `POST /admin/amenities`                          | `admin.amenities.store`             | -                       | `name`, `amenity_category_id`                                                                                               | `admin` + 2FA |
| `PUT /admin/amenities/order`                     | `admin.amenities.reorder`           | -                       | `order`: list of int, exactly every amenity id                                                                              | `admin` + 2FA |
| `PUT /admin/amenities/{amenity}`                 | `admin.amenities.update`            | -                       | `name`, `amenity_category_id` (same type as the amenity)                                                                    | `admin` + 2FA |
| `PUT /admin/amenities/{amenity}/active`          | `admin.amenities.active.update`     | -                       | `active`: required bool                                                                                                     | `admin` + 2FA |
| `POST /admin/amenities/categories`               | `admin.amenities.categories.store`  | -                       | `name`, `type` (`property` or `room`)                                                                                       | `admin` + 2FA |
| `PUT /admin/amenities/categories/order`          | `admin.amenities.categories.reorder`| -                       | `order`: list of int, exactly every category id                                                                             | `admin` + 2FA |
| `PUT /admin/amenities/categories/{amenityCategory}` | `admin.amenities.categories.update` | -                    | `name` only; sending `type` is a field error                                                                                | `admin` + 2FA |
| `DELETE /admin/amenities/categories/{amenityCategory}` | `admin.amenities.categories.destroy` | -                  | none                                                                                                                        | `admin` + 2FA |

Data classes:

```text
RoomTypeData         id, name, print_label, description, sell_unit, max_adults, max_children,
                     base_occupancy, smoking_allowed, pets_allowed, position, archived
RoomTypePhotoData    id, name, mime_type, size, order, url
AmenityData          id, name, type, type_label, category_id, category, active
AmenityCategoryData  id, name, type, amenities_count
AmenityPickerData    amenities: AmenityData[], selected_ids: int[]
```

`AmenityPickerData.amenities` contains active amenities of the type plus retired ones that are already ticked. `selected_ids` is what the switches show as on.

Form rules:

| Form route | Fields and rules | On success | On refusal |
| ---------- | ---------------- | ---------- | ---------- |
| Room type create/update | `name` required, trimmed, ≤100, unique among the property's active types ignoring case; `print_label` optional, ≤12, stored upper case; `description` optional, ≤2000; `sell_unit` required `room` or `bed` (`bed` only while `bedsOn`, or when the type already sells beds); `max_adults` 1–50; `max_children` 0–50; `base_occupancy` ≥1 and ≤ max adults + children; `smoking_allowed` and `pets_allowed` optional booleans | Create: redirect to `rooms.room-types.edit` with a success toast. Update: redirect to the same edit page with a success toast. No-change saves write no activity log. | Field errors are shown under the field. Archived type, bed feature off in the Action, or a raced duplicate answers with an error toast and rolls back. |
| Room type reorder | `order` present array of distinct integers, exactly the active room type ids | Redirect to the index with a success toast; same order writes nothing | Error toast: the list changed; reload. |
| Archive / restore | none | Redirect back (fallback index) with a success toast | Error toast: already archived / already active / name is taken by an active type. |
| Photo upload | `photos` required array 1–10; each file JPEG/PNG/WebP, ≤5120 KB, ≤24 megapixels, real content | Redirect back with a success toast | Field errors for file type, size or count. Too many total photos, archived type or a content mismatch answers with an error toast and stores nothing. |
| Photo reorder | `order` present array of distinct integers, exactly this type's photos | Redirect back with a success toast; same order writes nothing | Error toast: the photo list changed; reload. |
| Photo remove | none | Redirect back with a success toast | 404 when the photo belongs to another room type; error toast when the type is archived. |
| Room type amenity switch | `amenity_id` required int, `active` required bool | Redirect back. A success toast only when the state changed; a repeat writes nothing and shows no toast. | Field errors for a list or a non-number. Wrong amenity type, retired amenity turned on, archived room type and unknown amenity answer with an error toast. |
| Property amenity switch | same fields | Redirect back. A success toast only when the state changed. | Same as the room type switch, for property amenities. |
| Admin amenity create/update | `name` required, trimmed, ≤100, at least one letter or number, unique per type ignoring case; `amenity_category_id` required, existing, and on update of the same type | Redirect back with a success toast. A no-change update writes no activity log. | Field errors under `name` or `amenity_category_id`; a category of another type is a field error. |
| Admin amenity active | `active` required bool | Redirect back with a success toast | Error toast when it already has that state. |
| Admin amenity reorder | `order` exactly every amenity id | Redirect back with a success toast; same order writes nothing | Error toast: the list changed; reload. |
| Admin category create | `name` required, trimmed, ≤60, at least one letter or number, unique per type ignoring case; `type` required `property` or `room` | Redirect back with a success toast | Field errors. |
| Admin category update | `name` as above; `type` is prohibited | Redirect back with a success toast; same name writes nothing | Field error for a duplicate name or a sent `type`. |
| Admin category delete | none | Redirect back with a success toast | Error toast while any amenity, retired or active, still uses it. |

Ids in the URL (`roomType`, `photo`, `amenity`, `amenityCategory`) accept digits only. Text or a number longer than 18 digits answers 404.

## Results

```text
npm run check:fix
pass: Formatting completed for checked files (1.0s)
pass: Found no warnings or lint errors in 64 files

composer ci:check
vp check: All 128 files are correctly formatted
tsc --noEmit: passed
pint: passed
phpstan: passed, 0 errors
pest: 380 passed, 2577 assertions

composer audit
No security vulnerability advisories found.
```

CI on `main` passed for all four code commits: `feat(rooms): add room types`, `feat(rooms): add room type photos`, `feat(rooms): add shared amenities` and `feat(platform): edit the shared amenity list`.

## Open

- Room photos have no public URL yet. The booking engine will add the public disk; for now only `rooms.view` staff see them through `rooms.room-types.photos.show`.
- `sell_unit` is not locked once a room type has rooms; the table does not exist until slice 2. Add the rule with rooms.
- The Imagick branch of `PhotoSanitizer` (strip profiles) is not exercised: this machine and CI use GD. The test proves the GD path has no GPS and the code strips profiles when Imagick is present.
- Photo conversions (`thumb`, `web`) are not built. The edit page uses the original image; add conversions when the booking engine needs them.
- The frontend pages are not built. `rooms/room-types/index`, `rooms/room-types/edit`, `property/settings/amenities` and `admin/amenities/index` are the components the backend expects.
- The owner should run `php artisan migrate` and `php artisan db:seed --class=AmenitySeeder` (or `db:seed`) on a real database. The seeder is idempotent.
