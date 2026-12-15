# Roommah backend port

Goal: rebuild estatell's backend in this Laravel project, clean, secure and without unneeded code. The owner builds the frontend.

Source: `../estatell/estatell` at commit `352deaf75` (main, pulled 2026-12-11). Pinned so that executor and auditor read the same code. The auditor moves the pin, nobody else.

## Documents

| File                                       | What it holds                                      |
| ------------------------------------------ | -------------------------------------------------- |
| [AGENTS.md](../AGENTS.md)                  | Rules every agent follows                          |
| [architecture.md](architecture.md)         | Folder structure, modules, dependency direction    |
| [porting-rules.md](porting-rules.md)       | What to copy, what to cut, how to port one feature |
| [security.md](security.md)                 | Problems found in estatell that must not be copied |
| [packages.md](packages.md)                 | Approved and rejected packages                     |
| [decisions.md](decisions.md)               | Decision log                                       |
| [audit.md](audit.md)                       | How the auditor checks a slice                     |
| [handoff/TEMPLATE.md](handoff/TEMPLATE.md) | Report the executor writes after each slice        |
| [frontend-plan.md](frontend-plan.md)       | Page order, shared pieces and estimates for the UI |

Agents may suggest [optional parallel development with pull requests](parallel-workflow.md) when they detect other work. The normal slice workflow applies unless the owner opts in.

## Phases

| #   | Phase                                                                      | Needs    | Size | Status                                                |
| --- | -------------------------------------------------------------------------- | -------- | ---- | ----------------------------------------------------- |
| 00  | [Foundation](phases/00-foundation.md)                                      | -        | M    | Done                                                  |
| 01  | [Accounts and platform](phases/01-accounts-platform.md)                    | 00       | M    | Done                                                  |
| 02  | [Property and staff](phases/02-property-staff.md)                          | 01       | L    | Done                                                  |
| 03  | [Notifications and mail](phases/03-notifications.md)                       | 02       | M    | Done                                                  |
| 04  | [Catalogues and taxes](phases/04-catalogues.md)                            | 02       | M    | Done                                                  |
| 05  | [Rooms](phases/05-rooms.md)                                                | 02       | M    | Done                                                  |
| 06  | [Rates](phases/06-rates.md)                                                | 04, 05   | L    | Done                                                  |
| 07  | [Guests](phases/07-guests.md)                                              | 02       | M    | Done                                                  |
| 08  | [Stay and ledger core](phases/08-stay-ledger-core.md)                      | 06, 07   | L    | Done                                                  |
| 09  | [Reservations](phases/09-reservations.md)                                  | 08       | XL   | Done                                                  |
| 10  | [Folio operations and payments](phases/10-folio-payments.md)               | 09       | XL   | Done                                                  |
| 11  | [Front desk](phases/11-front-desk.md)                                      | 10       | XL   | Done                                                  |
| 12  | [Registration, housekeeping, guest requests](phases/12-stay-operations.md) | 11       | M    | Done                                                  |
| 13  | [Night audit](phases/13-night-audit.md)                                    | 12       | L    | Done                                                  |
| 14  | [Reports](phases/14-reports.md)                                            | 13       | L    | Done                                                  |
| 15  | [Channel manager](phases/15-channels.md)                                   | 13       | L    | Staging pending                                       |
| 16  | [Online payments, API and booking engine](phases/16-booking-engine.md)     | 13       | L    | Sandbox pending                                       |
| 17  | [Unit owners and statements](phases/17-owners.md)                          | 14       | M    | Passed                                                |
| 18  | [Door locks and self check-in](phases/18-self-check-in.md)                 | 16       | L    | Staging pending                                       |
| 19  | [City ledger and company portal](phases/19-city-ledger.md)                 | 14       | L    | Done                                                  |
| 20  | [Onboarding, partners, support, groups](phases/20-onboarding-groups.md)    | 14       | L    | Passed                                                |
| 21  | [Commissions, e-invoice, webhooks](phases/21-finance-compliance.md)        | 16, 19   | L    | Sandbox pending                                       |
| 22  | [AI assistant](phases/22-ai-assistant.md)                                  | 18       | M    | Passed                                                |
| 23  | [Meals, transport, facilities, packages](phases/23-hotel-extras.md)        | 14       | XL   | Done                                                  |
| 24  | [Release hardening](phases/24-release.md)                                  | 00 to 23 | M    | Built, audited, waiting on staging and owner sign-off |
| 25  | [Kiosk and card hardware](phases/25-kiosk.md)                              | 18       | M    | On request only                                       |

Phases 00 to 14 are a working PMS. Phases 15 to 23 can run in any order that respects "Needs". Phase 24 is the release. Phase 25 starts only when the owner asks.

The [combined backend audit](handoff/phase-15-16-integration.md) covers phases 15 and 16. Provider checks are still open. Phase 17 depends on the completed reports work in phase 14.

## Loop for each slice

1. The executor reads `AGENTS.md` and one phase file, and builds **one slice**.
2. The executor runs the definition of done, writes the handoff report, runs the final formatting checks in `AGENTS.md` and commits to its own branch.
3. The auditor checks it with [audit.md](audit.md) and answers **PASS** or **FIX** with a list.
4. On PASS the auditor rebases the branch onto `main`, fast-forwards and updates the status above. The executor takes the next slice.

## Prompt for an executor

```text
Read AGENTS.md, then docs/phases/NN-name.md. Build slice N only.
Source to port from: ../estatell/estatell (read-only, commit 352deaf75).
Follow docs/architecture.md, docs/porting-rules.md and docs/security.md.
Backend only. Fix security and quality problems as you port; do not copy them.
Write docs/handoff/phase-NN-slice-N.md with the check results.
Then follow "Before every commit and push" in AGENTS.md.
Commit to a new branch as AGENTS.md says, and stop.
```

## Prompt for the auditor

```text
Audit phase NN slice N using docs/audit.md. The report is docs/handoff/phase-NN-slice-N.md.
```
