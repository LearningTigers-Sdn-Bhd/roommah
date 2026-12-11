# Architecture

## Choice

Standard Laravel folders, grouped by module inside each one. `app/Actions/Folio`, `app/Models/Folio`, `app/Http/Controllers/Folio`.

Why not a `Modules/` folder or a modular package: Laravel's generators, model-factory, policy and event discovery work without setup, and no package is needed. estatell uses the same shape, so every ported file has an obvious source to audit against.

Three things change from estatell:

| estatell                                     | Roommah                          |
| -------------------------------------------- | -------------------------------- |
| 247 models and 286 enums in two flat folders | Grouped by module                |
| External API clients mixed into Services     | `app/Integrations/{Provider}`    |
| Modules import each other in circles         | One direction, checked by a test |

## Folder structure

```text
app/
├── Actions/{Module}/            Writes. One invokable class per verb
├── Services/{Module}/           Reads and calculations. Stateless
├── Data/{Module}/               Typed props sent to the frontend
├── Models/{Module}/             Relations, casts, scopes
│   └── User.php                 Stays at the root (Fortify and passkeys expect it)
├── Enums/{Module}/              Backed enums with their rules
├── Events/{Module}/             Facts that happened: StayCheckedIn
├── Listeners/{Module}/          Reactions, in the module that reacts
├── Jobs/{Module}/               Queued work. Thin: load, call an Action
├── Notifications/{Module}/
├── Integrations/{Provider}/     Channex, Curlec, Ttlock, MyInvois: client and contract
├── Features/                    Pennant flags, one class each
├── Http/
│   ├── Controllers/{Module}/
│   ├── Controllers/Api/{Family}/
│   ├── Middleware/
│   ├── Requests/{Module}/
│   └── Resources/{Family}/      JSON API output only
├── Policies/{Module}/
├── Providers/                   AppService, Fortify, Horizon, RateLimiting, Feature
├── Console/Commands/
├── Exceptions/
└── Support/                     Small shared helpers with no module

database/
├── factories/{Module}/          Same path as the model
├── migrations/                  One clean create migration per table
└── seeders/                     Reference data only, no demo data

routes/
├── web.php                      Requires the files below. No closures
├── staff/{module}.php           /p/{property:code}/...
├── admin.php  account.php  portal.php  owner.php  guest.php  group.php
├── api/{family}.php             booking, ai, kiosk
├── webhooks.php
└── console.php                  Schedule only

tests/
├── Arch/                        Module direction, file size, strict types
├── Feature/{Module}/
├── Unit/{Module}/               Pure calculations: tax, price, allocation
└── Support/                     Shared test helpers
```

Create a folder only when it gets its first file.

## Modules

A module may use modules in the same row **or lower**. It never uses a higher one.

| Level | Modules                                                                                                                            |
| ----- | ---------------------------------------------------------------------------------------------------------------------------------- |
| 9     | Reports, Portal, Group, Onboarding, AiAssistant                                                                                    |
| 8     | NightAudit, Channels, BookingEngine, SelfCheckIn, DoorLocks, Owners, CityLedger, Commissions, EInvoice, Webhooks, and hotel extras |
| 7     | FrontDesk, Registration, Housekeeping, GuestRequests                                                                               |
| 6     | Reservations                                                                                                                       |
| 5     | Folio, Payments                                                                                                                    |
| 4     | Rates, Availability                                                                                                                |
| 3     | Catalogues, Rooms, Guests, Companies                                                                                               |
| 2     | Property, Staff, Notifications, BusinessDates                                                                                      |
| 1     | Accounts, Platform                                                                                                                 |
| 0     | Support                                                                                                                            |

Within one row, two modules must not use each other in both directions. Models are exempt: an Eloquent relation may point at any model.

### Breaking estatell's circles

| estatell today                                                                                                                                   | Roommah                                                                   |
| ------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------- |
| `Services/NightAudit/CurrentBusinessDate`, `FirstBusinessDate`, `NextDocumentNumber` are used by almost every module (`Folio` alone: 36 imports) | Move to `BusinessDates`, level 2                                          |
| `NightAudit/PostRoomCharges`, `PostMissedNights`, `PostScheduledAddOns` are used by FrontDesk                                                    | Move to `Folio`. Night audit calls them                                   |
| `Reservations/UnitNationality` is used by Folio for tourism tax                                                                                  | Move to `Guests`                                                          |
| `FrontDesk/ExtendStay`, `MarkNoShow` are used by NightAudit                                                                                      | Keep. NightAudit is the higher level                                      |
| `FrontDesk` rules used by Reservations (`UnitStayResult`, undo rules, `StayDay`)                                                                 | Reservation pages that mix both move to FrontDesk                         |
| `FrontDesk/CheckOutSettlement` is used by Payments                                                                                               | Pass the result in as a value                                             |
| `Concierge` imports `Kiosk` 31 times                                                                                                             | Shared parts become `SelfCheckIn`. A kiosk is later one more client of it |
| `TriggerWebhook` and e-invoice calls inside FrontDesk, Guests, Folio                                                                             | Dispatch an event. The higher module listens                              |
| `Folio` checks `EInvoice/FolioEInvoiceLock`                                                                                                      | `Folio` owns a `FolioLock` contract. EInvoice binds it in phase 21        |

When a circle seems unavoidable, use an event (something happened) or a contract owned by the lower module (it needs an answer). Do not add an exception to the test without a row in `decisions.md`.

## Layers

```text
Route (auth, property.access, can:) → Form Request → Controller
    → Action (write)  or  Service (read)
    → Model → PostgreSQL
Action → Event → Listener → Job → Integration
```

- **Expected refusals** (room already taken, wrong status) return a result object or throw one `ActionRefused` exception that rolls the transaction back. Actions never call `abort()`.
- **Events** are dispatched after commit (`ShouldDispatchAfterCommit`).
- **Jobs** that call outside are unique, have `$tries`, `backoff()` and a timeout, and are safe to run twice.

## Database

- **PostgreSQL** in development, tests and production. SQLite cannot run the partial unique indexes, CHECK and exclusion constraints that stop double bookings.
- One fact in one place. Foreign keys with explicit delete behavior. No copied labels, no stored balances.
- `jsonb` only for raw provider payloads, audit diffs and frozen issued documents.
- Stay dates are `date`. Timestamps are UTC and shown in the property's time zone.
- Index every foreign key and every column used to filter or sort a list.
- Guard invariants twice: in code for a friendly message, in the database for safety.
- `Relation::enforceMorphMap()`, so class names never reach the database.
- `Model::shouldBeStrict()` outside production.

## Property context

Staff URLs are `/p/{property:code}/...`. `EnsurePropertyAccess` resolves the property, checks membership, sets the permission team and URL defaults. Nested route models use `scopeBindings()`. An id taken from the request body is validated with `Rule::exists(...)->where('property_id', $property->id)`.

## Frontend boundary

The backend renders `Inertia::render('{module}/{page}', Data)`. The page file may not exist yet, so phase 00 sets `inertia.testing.ensure_pages_exist` to false. Props are `spatie/laravel-data` classes, and TypeScript types are generated from them. The types are the contract with the owner's frontend.
