# Phase 23 slice 5: Facilities setup

## Built

- Facilities and Activities have separate property settings lists. Set item/person capacity, charge basis, fixed or manual price, private price, taxes, availability and crew requirements. Move between lists and reorder active entries without moving the other kind.
- Facility sessions support fixed times and back-to-back ranges. Activity guides and boats have independent catalogues and archive instead of deleting referenced identities.
- The Facilities flag starts off. Platform admins enable it for one property; staff routes return 404 when disabled. Existing facility data is kept.

## Ported from estatell

| estatell                                                                                 | Roommah                                                   | Change                                                                                                                     |
| ---------------------------------------------------------------------------------------- | --------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `CreateFacility`, `UpdateFacility`, `ChangeFacilityKind`, `ReorderFacilities`            | `SaveFacility`, `SetFacilityActive`, `OrganizeFacilities` | One transaction per facility and linked charge item; keep kinds and order separate.                                        |
| Settings of sessions, guides and boats                                                   | `app/{Actions,Data,Http}/.../Facilities`                  | Share the property boundary and catalogue naming rules.                                                                    |
| `Facility`, `FacilitySession`, `FacilityGuide`, `FacilityBoat`                           | `app/Models/Facilities` and migrations `050100`–`050400`  | Composite property constraints and indexes. December kind, crew needs and archived roster changes folded into the creates. |
| Facility charge category                                                                 | `050000`, `TransactionCategory`, catalogue settings scope | Excluded from generic catalogue edits; remains a normal charge code for the ledger.                                        |
| `FacilitySettingsTest`, settings cases from `ActivityCrewTest` and `ActivitySessionTest` | `tests/Feature/Facilities`                                | Ported configuration, validation, feature access and cross-property behavior.                                              |

## Fixed while porting

| Problem                                                                                           | Fix                                                                                 | Test                              |
| ------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- | --------------------------------- |
| Generic charge-item edits can break the link between facility availability, price and charge item | Exclude generated Facility items from the generic settings list, update and reorder | Facility catalogue isolation test |
| Wrong-property or wrong-kind settings can find a facility by ID                                   | Constrain bindings by property and settings kind; scope sessions to their facility  | Settings scope and session tests  |

## Behavior changes

Facility charge items are managed from Facilities settings (D-030). No separate venue or activity dependency on Transportation.

## Frontend contract

All staff paths start at `/p/{property:code}/settings`. Require `settings.manage` and active `facilities` flag. Off or wrong kind/property: 404.

| Method and path                                        | Route name suffix                                                           | Page or form                                                                |
| ------------------------------------------------------ | --------------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| GET `/{facilities                                      | activities}`                                                                | `settings.{kind}.index`                                                     | `settings/facilities/index`: `kind`, `facilities: FacilityData[]`, `currency`, `bookedByOptions`, `rateBasisOptions`, `taxOptions`.                                 |
| GET `/{facilities                                      | activities}/{facility}`                                                     | `settings.{kind}.show`                                                      | `settings/facilities/show`: `kind`, `facility: FacilityData`, same options as list.                                                                                 |
| POST `/{facilities                                     | activities}`, PUT `/{facilities                                             | activities}/{facility}`                                                     | `settings.{kind}.store/update`                                                                                                                                      | `name`, `booked_by`, `capacity`, `rate_basis`, `default_amount` or `charge_by_hand`, optional `description`, `code`, `private_amount`, `active`, `needs_guide`, `needs_boat`, `tax_ids`. |
| PATCH `/{facilities                                    | activities}/{facility}/active`                                              | `settings.{kind}.active`                                                    | Required `active` boolean.                                                                                                                                          |
| PATCH `/{facilities                                    | activities}/{facility}/kind`                                                | `settings.{kind}.move`                                                      | Required `kind` (`facility` or `activity`).                                                                                                                         |
| PUT `/{facilities                                      | activities}/order`                                                          | `settings.{kind}.reorder`                                                   | `ids`: all active IDs of that kind, in requested order.                                                                                                             |
| GET/POST `/{facilities                                 | activities}/{facility}/sessions`, PUT/DELETE `…/sessions/{facilitySession}` | `settings.{kind}.sessions.index/store/update/destroy`                       | `settings/facilities/sessions`: `kind`, `facility`, `sessions`, `sessionLengths`, `currency`. Save `starts_at`, `ends_at` (`H:i`), and on create optional `length`. |
| GET/POST `/activities/{guides                          | boats}`, PUT/DELETE `…/{facilityGuide                                       | facilityBoat}`                                                              | `settings.activities.{guides                                                                                                                                        | boats}.index/store/update/destroy`                                                                                                                                                       | `settings/activities/guides` or `settings/activities/boats`; `name`, optional `active`, optional `phone` for a guide or `seats` for a boat. |
| POST `/admin/properties/{property}/facilities/feature` | `admin.properties.facilities.feature`                                       | Required `active` boolean; platform admin with 2FA. Not under staff prefix. |

## Results

- Facilities: 18 passed, 257 assertions on isolated PostgreSQL.
- Catalogues: 106 passed, 653 assertions. Architecture: 9 passed.
- Pint dirty and PHPStan passed, zero errors. Composer audit found no advisories.

## Open

- Facility bookings, slot crew assignment, upcoming-booking guards and posted charges are implemented in the next slice. No frontend edits.
