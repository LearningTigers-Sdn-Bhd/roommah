# Frontend plan

Goal: build the pages for the backend that phases 00 to 23 deliver. The owner leads the frontend. This plan sets the order, the shared pieces to build first and a rough time per wave.
Waves 0 to 4 are merged. Their page lists, estimates and package choices are in `docs/handoff/frontend-wave-N.md` and `decisions.md`. [Wave 5](handoff/frontend-wave-5.md) is implemented on `feat/guest-facing-extras` and awaits independent audit and merge.

## Reference: estatell frontend

estatell (`../estatell/estatell/resources/js`) has a React frontend on the same stack. It is a reference, not a source to copy whole: its props do not match Roommah's. Read a component, then write it clean against Roommah's props. Skip `pos`, `restaurant`, `accounting` and anything else on the cut list in `porting-rules.md`.

## Folder structure

Split by portal at the top, then by feature. Never by staff role.

- **Portals** (platform admin, staff, unit owner, company portal, partner, group, guest) have their own users, layout, sidebar and middleware. Each gets its own layout.
- **Staff roles** (Owner, Manager, Front desk, Housekeeping, Finance in `DefaultRoleEnum`) are bundles of permissions that a property can edit. They share the same pages. Permissions hide buttons and menu items.
- **Features** (reservations, folio, front desk, rates…) match the backend modules in `app/Actions/{Module}`, so a bug moves from page to controller to action in one module.

```text
resources/js/
  app.tsx
  pages/                    One file per Inertia::render() path. The backend fixes the path
    reservations/folio.tsx  ← Inertia::render('reservations/folio')
    admin/properties/index.tsx
    owner/statement.tsx
  layouts/                  One folder per portal
    admin/                  admin-layout.tsx, nav.ts
    staff/                  staff-layout.tsx, nav.ts
    owner/  portal/  partner/  group/  guest/
    auth/  settings/        From the starter kit
  features/                 Components used by one feature only
    reservations/           reservation-form.tsx, quote-summary.tsx, guest-list-table.tsx
    folio/                  folio-lines-table.tsx, post-charge-dialog.tsx, refund-dialog.tsx
    front-desk/  rates/  rooms/  guests/  housekeeping/  city-ledger/  finance/  admin/  owner/ …
  components/
    ui/                     shadcn parts only. Change them only to restyle
    app/                    Shared pieces used by two or more features:
                            data-table, page-header, filter-bar, money-text, money-input,
                            date-text, date-picker, date-range-picker, status-badge,
                            enum-select, form-section, save-bar, empty-state, can.tsx
  hooks/                    Shared hooks: use-permissions, use-business-date, use-flash-toast
  lib/                      Plain functions with no React: format-money, format-date, cn
  types/                    generated.d.ts (from the backend) and hand-written shared types
  actions/  routes/         Wayfinder output. Generated, never edited
```

### Where a file goes

| You are writing                          | Put it in                          |
| ---------------------------------------- | ---------------------------------- |
| A page the backend renders               | `pages/` at the exact render path  |
| A part used by one feature only          | `features/{feature}/`              |
| A part used by two or more features      | `components/app/`                  |
| A shadcn part                            | `components/ui/`                   |
| A portal's layout, sidebar and menu list | `layouts/{portal}/`                |
| A hook used in more than one feature     | `hooks/`                           |
| A hook for one feature                   | `features/{feature}/use-*.ts`      |
| A function with no React                 | `lib/`                             |
| A type for one feature's props           | Next to the component that uses it |

Move a file from `features/` to `components/app/` when a second feature needs it, not before.

### Rules that keep it easy to find and debug

- **Names.** Files are kebab-case and named for what they show: `post-charge-dialog.tsx`, not `dialog2.tsx` or `utils.tsx`. One exported component per file, named like the file (`PostChargeDialog`).
- **Pages are thin.** A page reads its props, picks the layout and arranges feature components. Forms, tables, dialogs, state and requests live in `features/`. About 150 lines is a guide, not a limit.
- **File size is a soft limit (D-047).** 300 lines is a signal to look, not a rule that fails a build. The backend keeps its hard limit, enforced by `FileSizeTest`. When a frontend file passes 300 lines, the auditor asks one question: does it do more than one job?
    - It mixes jobs, such as a page holding a form, a table and a dialog: split it, one file per job, in `features/{area}/`.
    - It does one job, such as one long form or one dialog: keep it. Never split one idea into tiny wrappers to pass a number.
    - A page holds logic (form state, calculations, requests): move the logic into `features/`, so the page only arranges components.
- **Props match the controller.** Type a page's props from `types/generated.d.ts` when a Data class exists. Otherwise write the type next to the page with the same keys the controller sends. Never rename a prop on the way in.
- **No cross-feature imports.** `features/folio` does not import from `features/reservations`. Shared code moves to `components/app/`. This keeps a bug inside one folder.
- **No barrel files** (`index.ts` that re-exports a folder). Import the file directly, so "go to definition" lands on the real file.
- **Data comes from Inertia.** No `fetch` in components. Reloads use Inertia partial reloads or deferred props. Mutations use Wayfinder actions with `useForm` or `<Form>`.
- **One way to show money, dates, status and errors.** Always `money-text`, `date-text`, `status-badge` and the form error component. A wrong amount on screen then has one place to check.
- **Permissions in one place.** `use-permissions` and `<Can permission="folio.reverse">` read the shared props. No permission strings scattered in `if` statements.
- **Tests sit next to the code.** `folio-lines-table.test.tsx` beside `folio-lines-table.tsx`.

### Tracing a bug

| Symptom                           | Look in                                                                   |
| --------------------------------- | ------------------------------------------------------------------------- |
| Wrong data on a page              | The controller in `Inertia::render('x/y')`, then `pages/x/y.tsx`          |
| Wrong amount or date format       | `components/app/money-text.tsx` or `date-text.tsx`, then `lib/`           |
| A button shows for the wrong user | `hooks/use-permissions.ts`, then the permission the route's `can:` checks |
| A form posts to the wrong place   | The Wayfinder import at the top of the form                               |
| A menu item is missing            | `layouts/{portal}/nav.ts`                                                 |

## Rules for every page

- Props come from the controller. Do not calculate prices, tax, availability or balances in the browser. Show what the server sends.
- Money comes as a string. Format it with one `money-text` helper. Never turn it into a float.
- Dates are the property's business date and timezone. Format them with one `date-text` helper.
- Routes come from Wayfinder (`@/actions` or `@/routes`). No hard-coded URLs.
- Forms use Inertia's `useForm` or `<Form>`, and show the server's validation errors next to each field.
- Refusals from the server are shown as written. They already name the problem and the next step.
- Deferred props show a skeleton while they load.
- Every action button respects the user's permissions from shared props. The server still checks.

## Wave 5: Guest-facing and extras

| Area          | Pages                                                                                                                       |
| ------------- | --------------------------------------------------------------------------------------------------------------------------- |
| Self check-in | `self-check-in/entry`, `self-check-in/stay`                                                                                 |
| AI assistant  | `ai-assistant/inbox`                                                                                                        |
| Hotel extras  | Meals, transport, boats, transfers, facilities, events and packages. See the [coverage matrix](handoff/frontend-wave-5.md). |

The separate `roommah-booking-microsite` will use `routes/api/booking.php` for public booking and checkout. Roommah retains website configuration, payments and booking rules, guest self check-in, walk-ins, stay management and guest chat (D-051). Kiosk and card hardware remain outside this wave.

## Working with agents

Decided on 2026-12-15 (D-046, D-048): agents build the pages and ship each wave through a pull request.

- Each wave has its own branch from the latest `main`, such as `feat/setup-pages`, and one pull request. It merges with **Create a merge commit** after CI passes (D-050), and the branch is deleted.
- One slice is one area of one wave, with its own commits and a section in `docs/handoff/frontend-wave-N.md`.
- For each page, the slice lists the controller that renders it and the props it uses.
- After each slice: `npm run check`, `npm run types:check` and `npm run build` pass, plus `composer lint:check` and the Feature tests for any backend change. Then commit and push the branch.
- A missing prop or a small backend fix may be made in the same slice, with its test and in its own commit.
- The agent checks each page in the browser, light and dark. The owner runs the dev server.
- The prompt to start a wave is in [README.md](README.md#prompt-for-a-frontend-agent).
