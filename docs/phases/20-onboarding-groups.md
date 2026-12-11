# Phase 20: Onboarding, partners, support, groups

Bring a new property in, help it, and run many together.

## Read

- estatell `docs/17-onboarding/01` to `06`, `docs/01-platform/04`, `10`, `docs/03-staff/05`

## Port from estatell

Paths are under `../estatell/estatell/app`. Take only what the slices need.

- `Actions/Onboarding`, `Services/Onboarding` (without Wastays)
- Partner and impersonation parts of `Actions/Platform`, `Services/Platform`
- `Services/Group`, `Http/Controllers/Group`, `Http/Controllers/Partner`

## Tables

`onboarding_skips`, `go_live_reviews`, `go_live_review_flags`, `recommended_item_dismissals`, `partners`, `partner_invitations`

## Slices

One slice is one piece of work, one handoff report and one audit.

| #   | Slice           | Build                                                        |
| --- | --------------- | ------------------------------------------------------------ |
| 1   | Onboarding      | Owner setup link, wizard steps, progress, reminders.         |
| 2   | Go-live         | Request, approve, reject, open the first business date.      |
| 3   | Partners        | Invite, own properties only.                                 |
| 4   | Support access  | View as staff, with reason, notice and audit.                |
| 5   | Group mode      | Dashboard, forecast, reports and bookings across properties. |
| 6   | Admin dashboard | Trends and search.                                           |

## Watch out

- Wizard steps call the normal settings Actions. Do not write a second copy.
- Progress is calculated from data.
- During support access, block passwords, roles, security and payouts. Every entry in the log names the real person.
- Group totals never mix currencies.

## Must be tested

- Support access cannot reach a blocked route
- A partner gets 404 for another partner's property
- A group user sees only the properties they were given

## Done when

A new owner can go live alone, and support can help safely. SEC-17 is closed.
