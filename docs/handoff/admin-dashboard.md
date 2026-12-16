# Admin dashboard

## Built

- Property overview, status filters, recent properties and interactive three- and six-month growth trends.
- Prioritized tasks with local audit delays, property names and a completion message.
- Monthly commission revenue by service and currency, plus the next payout and date.
- Shared shell spacing and an optional, per-user 24-hour two-factor reminder snooze.

## Behavior changes

- New admins see a first-property guide instead of empty charts. The task list stays visible when empty.
- Required two-factor reminders cannot be dismissed. Restricted admins receive no finance data, even on partial reloads.
- Revenue follows commission due dates and includes signed reversals. The payout matches the Commissions page. No posting or payout rules changed.

## Frontend contract

| Method and URL | Route name      | Page component  | Props                                             | Permission                                                       |
| -------------- | --------------- | --------------- | ------------------------------------------------- | ---------------------------------------------------------------- |
| GET /admin     | admin.dashboard | admin/dashboard | Deferred summary and todo; separate finance group | Platform admin; finance follows the commission two-factor policy |

## Results

- Pint passed. PHPStan passed with 0 errors.
- Dashboard, two-factor and commission tests: 19 passed, 326 assertions.
- Composer audit found no security advisories.
- Frontend formatting, lint, TypeScript and production build passed.
- Chrome: live dashboard and ledger navigation checked. Isolated fixtures covered mobile and desktop widths, task expansion, currency switching, negative revenue and restricted access.

## Open

Live demo data had no pending tasks or posted commissions. Populated states were checked with fixtures.
