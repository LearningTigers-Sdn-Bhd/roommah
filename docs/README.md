# Roommah

Roommah is a property management system (PMS) for hotels, homestays and serviced apartments. Its backend is a clean rebuild of estatell's backend (`../estatell/estatell` at commit `352deaf75`), without the parts Roommah does not need. The frontend is built on top of it in waves.

Last updated: 2026-12-16.

## Where we are

| Part     | State                                                       | Next step                                                                                          |
| -------- | ----------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| Backend  | **Built.** Phases 00 to 24 are on `main`. 2,031 tests pass. | Staging round for the provider checks, then the owner signs off phase 24.                          |
| Frontend | Waves 0 to 5 on `main`.                                     | Finish the open manual and browser checks in the wave reports.                                     |
| Release  | Deploy and rollback scripts ready. Nothing deployed.        | The owner sets up staging and production with [deploy.md](deploy.md) and [staging.md](staging.md). |

New backend work is now only fixes, and the small changes the frontend needs (for example a missing prop). Phase 25 starts only when the owner asks.

## Documents

| File                                       | What it holds                                          |
| ------------------------------------------ | ------------------------------------------------------ |
| [AGENTS.md](../AGENTS.md)                  | Rules every agent follows                              |
| [architecture.md](architecture.md)         | Folder structure, modules, dependency direction        |
| [frontend-plan.md](frontend-plan.md)       | Frontend folders, page rules, waves and estimates      |
| [porting-rules.md](porting-rules.md)       | What to copy from estatell, what to cut                |
| [security.md](security.md)                 | Security register. Every row is closed or deferred     |
| [packages.md](packages.md)                 | Approved and rejected packages                         |
| [decisions.md](decisions.md)               | Decision log                                           |
| [git.md](git.md)                           | Commits, pull requests, merge and pre-commit checks    |
| [audit.md](audit.md)                       | How the auditor checks a slice                         |
| [deploy.md](deploy.md)                     | Server setup, environment, deploy, rollback and checks |
| [staging.md](staging.md)                   | Staging setup and the provider sandbox checks          |
| [restore.md](restore.md)                   | Backups and the restore drill                          |
| [handoff/](handoff/)                       | One report per slice, with results and the audit       |
| [handoff/TEMPLATE.md](handoff/TEMPLATE.md) | Template for those reports                             |

## Phases

Backend phases. Status words: **Done** means built, audited and merged. **Passed** means the same, with nothing left open. **Staging pending** and **Sandbox pending** mean the code is done and audited, but a check against the real provider is still open. Those checks need the owner's accounts.

| #   | Phase                                                                      | What it gives                                                            | Status                                                |
| --- | -------------------------------------------------------------------------- | ------------------------------------------------------------------------ | ----------------------------------------------------- |
| 00  | [Foundation](phases/00-foundation.md)                                      | Strict base: modules, money, enums, CI                                   | Done                                                  |
| 01  | [Accounts and platform](phases/01-accounts-platform.md)                    | Sign-in, passkeys, two-factor, platform admins                           | Done                                                  |
| 02  | [Property and staff](phases/02-property-staff.md)                          | Properties, staff invites, roles, property isolation                     | Done                                                  |
| 03  | [Notifications and mail](phases/03-notifications.md)                       | Inbox, email preferences, mail log                                       | Done                                                  |
| 04  | [Catalogues and taxes](phases/04-catalogues.md)                            | Charge items, taxes, discounts, payment methods                          | Done                                                  |
| 05  | [Rooms](phases/05-rooms.md)                                                | Room types, rooms, beds, room blocks                                     | Done                                                  |
| 06  | [Rates](phases/06-rates.md)                                                | Rate plans, prices per night, restrictions                               | Done                                                  |
| 07  | [Guests](phases/07-guests.md)                                              | Guest profiles, ID documents, privacy                                    | Done                                                  |
| 08  | [Stay and ledger core](phases/08-stay-ledger-core.md)                      | Stays, availability, the immutable ledger                                | Done                                                  |
| 09  | [Reservations](phases/09-reservations.md)                                  | Create, view and change bookings                                         | Done                                                  |
| 10  | [Folio operations and payments](phases/10-folio-payments.md)               | Bills, payments, refunds, receipts                                       | Done                                                  |
| 11  | [Front desk](phases/11-front-desk.md)                                      | Arrivals, departures, room moves, timeline                               | Done                                                  |
| 12  | [Registration, housekeeping, guest requests](phases/12-stay-operations.md) | Registration cards, cleaning, requests                                   | Done                                                  |
| 13  | [Night audit](phases/13-night-audit.md)                                    | Automatic end of day and room charges                                    | Done                                                  |
| 14  | [Reports](phases/14-reports.md)                                            | Daily report, guest list, performance, tax reports                       | Done                                                  |
| 15  | [Channel manager](phases/15-channels.md)                                   | Booking.com, Airbnb and others through Channex                           | Staging pending: Channex staging                      |
| 16  | [Online payments, API and booking engine](phases/16-booking-engine.md)     | Guests book and pay online with Curlec                                   | Sandbox pending: Curlec test mode                     |
| 17  | [Unit owners and statements](phases/17-owners.md)                          | Owner portal, monthly statements, payouts                                | Passed                                                |
| 18  | [Door locks and self check-in](phases/18-self-check-in.md)                 | TTLock PINs, check-in by phone                                           | Staging pending: TTLock with a test lock              |
| 19  | [City ledger and company portal](phases/19-city-ledger.md)                 | Company accounts, AR invoices, aging, company portal                     | Done                                                  |
| 20  | [Onboarding, partners, support, groups](phases/20-onboarding-groups.md)    | New property setup, partners, support view, property groups              | Passed                                                |
| 21  | [Commissions, e-invoice, webhooks](phases/21-finance-compliance.md)        | Platform commission, LHDN e-invoice, outgoing webhooks                   | Sandbox pending: LHDN sandbox                         |
| 22  | [AI assistant](phases/22-ai-assistant.md)                                  | Guest chat that answers questions and quotes rooms                       | Passed                                                |
| 23  | [Meals, transport, facilities, packages](phases/23-hotel-extras.md)        | Meal plans, boats and transfers, facility bookings, packages             | Done                                                  |
| 24  | [Release hardening](phases/24-release.md)                                  | Security review, load test, backups, alerts, deploy and rollback scripts | Built, audited, waiting on staging and owner sign-off |
| 25  | [Kiosk and card hardware](phases/25-kiosk.md)                              | Lobby kiosk, door card writer, MyKad reader                              | Not built. Only when the owner asks                   |

The [combined audit for phases 15 and 16](handoff/phase-15-16-integration.md) covers channels and the booking engine together.

## Open items for the owner

One staging round closes phases 15, 16, 18, 21 and 24. Follow [staging.md](staging.md):

1. Set up a staging server and domain, then deploy with [deploy.md](deploy.md).
2. Check `/up`, Horizon and the scheduler.
3. Run each provider once in test mode: Channex, Curlec, TTLock with a test lock, LHDN and Millionsend.
4. Run the two-user race: two staff book the last room at the same moment. Only one booking may succeed.
5. Trigger one error and check that the alert email arrives.
6. Turn on daily scheduled backups in Coolify and restore one.
7. Sign off phase 24. Report anything that fails, and an agent fixes it.

## Frontend waves

Details, page lists and estimates are in [frontend-plan.md](frontend-plan.md).

| Wave | Area                                                           | Status                                                                              |
| ---- | -------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| 0    | Foundation: layouts, navigation, shared components, taxes page | Merged. [Report](handoff/frontend-wave-0.md)                                        |
| 1    | Daily PMS: dashboard, reservations, folio, front desk, rates   | Merged and audited. [Report](handoff/frontend-wave-1.md). Browser check open        |
| 2    | Setup: catalogues, property settings, account                  | On `main`. [Report](handoff/frontend-wave-2.md#audit)                               |
| 3    | Back office: reports, finance, city ledger                     | Audited. [Report](handoff/frontend-wave-3.md#independent-audit)                     |
| 4    | Portals and admin: platform admin, owner, company, partner     | Audited. [Report](handoff/frontend-wave-4.md#independent-audit). Browser check open |
| 5    | Guest-facing and extras                                        | Audited. [Report](handoff/frontend-wave-5.md#independent-audit). Manual checks open |

## How work runs now

The backend is finished. Changes reach `main` by the rule in [git.md](git.md#how-a-change-reaches-main-d-048) (D-048):

- **Big changes go through a pull request:** a new feature, a frontend wave or slice, a big fix, a migration, money or tax logic, sign-in, permissions or security, a new package. Branch from `main`, open a pull request, wait for CI to pass, then merge with **Create a merge commit** and delete the branch (D-050).
- **Small changes by the owner go straight to `main`:** docs, typos, config tweaks, a small fix in one to three files with no migration.
- **Other contributors always use a branch and a pull request**, for every change.
- A frontend wave uses one branch, such as `feat/setup-pages`. Each slice is one area of the wave, in its own commits, with a section in `docs/handoff/frontend-wave-N.md`.
- A backend change the pages need (a missing prop, a small fix) goes in the same pull request, with its test and in its own commit.
- Never force-push `main`. Never commit secrets or guest data.

## Prompt for a frontend agent

```text
Read AGENTS.md, then docs/frontend-plan.md ("Folder structure", "Rules for every
page" and wave N). Read the last frontend handoff report in docs/handoff/.
Build wave N, slice by slice, on a new branch from the latest main, such as
feat/setup-pages. You may edit resources/js and resources/css.
For each page, the controller that calls Inertia::render() and its Data classes
are the contract. A missing prop may be added in the backend with its test, in
its own commit.
After each slice: run npm run check, npm run types:check and npm run build, plus the
Feature tests for any backend change and composer lint:check. Update
docs/handoff/frontend-wave-N.md, then commit and push the branch.
After the last slice, open a pull request to main with gh pr create and fill in
the template. Wait until CI passes and fix any failure. Do not merge: stop and
report the pull request link, what you verified and what you did not.
```

## Prompt for the auditor

```text
Audit frontend wave N slice M (or backend phase NN slice M) using docs/audit.md.
The report is in docs/handoff/. Fix small problems yourself, then report PASS or
FIX with a list.
```
