# Phase 17: Unit owners and statements

Many owners, one building, a clear monthly statement.

## Read

- estatell `docs/36-unit-owners/01` to `04`, `docs/37-owner-statements/01` to `05`, `07`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/UnitOwners`, `Services/UnitOwners`, `Actions/OwnerStatements`, `Services/OwnerStatements` (merged into `Owners`)
- `Http/Middleware/EnsureUnitOwnerAccess`

## Tables

`unit_owners`, `unit_owner_users`, `unit_owner_bank_accounts`, `room_owner_contracts`, `owner_statements`, `owner_payments`, `property_costs`, `property_cost_rooms`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice        | Build                                                |
| --- | ------------ | ---------------------------------------------------- |
| 1   | Owners       | Owners, dated ownership, encrypted bank details.     |
| 2   | Costs        | Property costs shared between units.                 |
| 3   | Statements   | Calculate, issue, void, PDF, payment, forecast.      |
| 4   | Owner portal | Invitation, dashboard, stays, statements. Read only. |

## Watch out

- An issued statement is frozen.
- Shares must add up to the last sen. Keep estatell's allocation order.
- Ownership changes in the middle of a month. Use the date of the night.
- Owners see only their units, and no guest contact details.

## Must be tested

- Split of RM 100.00 between three units adds up
- Another owner's unit, stay or PDF answers 404
- Issuing twice gives one statement

## Done when

An owner can sign in and see a correct statement.
