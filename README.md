<div align="center">

# Roommah

**Property management for homestays, villas, resorts and small hotels.**

One system for bookings, the front desk, billing, online sales, unit owners and guest self check-in. Built for Malaysia first.

![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-18-4169E1?logo=postgresql&logoColor=white)
![Redis](https://img.shields.io/badge/Redis-7-DC382D?logo=redis&logoColor=white)
![Inertia](https://img.shields.io/badge/Inertia-3-9553E9?logo=inertia&logoColor=white)
![React](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black)
![Tailwind CSS](https://img.shields.io/badge/Tailwind%20CSS-4-06B6D4?logo=tailwindcss&logoColor=white)

</div>

## What it does

| Area         | Highlights                                                                        |
| ------------ | --------------------------------------------------------------------------------- |
| Front office | Reservations, front desk board and timeline, check-in and check-out, room moves   |
| Operations   | Housekeeping, guest requests, registration cards, automatic night audit           |
| Money        | Folios, payments and refunds, taxes, company credit (city ledger), LHDN e-invoice |
| Selling      | Rate plans and calendar, Booking.com and Airbnb through Channex, online booking   |
| Guests       | Guest profiles and ID documents, TTLock door PINs, self check-in by phone         |
| Owners       | Many owners in one building, monthly statements and payouts, owner portal         |
| Resort       | Meal plans, boats and transfers, facilities, events and packages                  |
| Platform     | Onboarding new properties, partners and property groups, commissions, webhooks    |

## Who uses it

| Portal         | For                                                |
| -------------- | -------------------------------------------------- |
| Staff          | Front desk, housekeeping, managers and the owner   |
| Owner          | Unit owners checking their statements and payouts  |
| Company        | Companies that book now and pay later              |
| Partner, group | Partners and groups that run several properties    |
| Guest          | Online booking, self check-in and the AI assistant |
| Platform admin | The Roommah team: onboarding, support, commissions |

## How it stays correct

- **Every property is isolated.** Each query is scoped to one property. A record of another property answers "not found".
- **The ledger is never edited.** Charges and payments are never changed or deleted. A correction is a reversal line.
- **Money is exact.** No floats anywhere: decimal columns and `brick/money`.
- **The server decides.** Prices, availability, taxes and balances are calculated on the server, never sent by the browser.
- **Days close on the business date.** The night audit posts room charges once per night, by the property's business date, not the calendar date.

## Status

| Part     | State                                                                                  |
| -------- | -------------------------------------------------------------------------------------- |
| Backend  | Complete. Over 2,000 tests pass.                                                       |
| Frontend | The shell and the daily PMS pages are built. Setup, back office and portals come next. |
| Release  | Not deployed yet. Staging and provider sandbox checks come first.                      |

Progress by phase and wave: [docs/README.md](docs/README.md).

## Tech stack

Laravel 13 on PHP 8.5, PostgreSQL 18 and Redis 7 (cache, sessions, queues with Horizon). React 19 with Inertia 3, TypeScript, Tailwind CSS 4 and shadcn/ui. Wayfinder generates typed routes. Tests run with Pest.

Integrations: Channex (channels), Curlec (online payments), TTLock (door locks), LHDN MyInvois (e-invoice) and MillionSend (email).

## Run it locally

You need PHP 8.5, Composer, Node.js 22 or newer, PostgreSQL 18 and Redis 7.

```bash
createdb dev_db_roommah
cp .env.example .env        # then set DB_USERNAME and DB_PASSWORD
composer setup              # install, migrate and build
composer dev                # app, queue, logs and Vite on localhost:8000
```

For demo data, set `DEMO_ADMIN_EMAIL` and `DEMO_ADMIN_PASSWORD` in `.env`, then run `php artisan db:seed --class=DemoSeeder`. It creates three hotels with a week of stays and one platform admin who owns all three. Run it again to change the password. It refuses to run in production.

| Task                             | Command             |
| -------------------------------- | ------------------- |
| Run the tests                    | `composer test`     |
| Run everything CI runs           | `composer ci:check` |
| Fix PHP formatting               | `composer lint`     |
| Fix frontend formatting and lint | `npm run check:fix` |

## Project layout

```text
app/            Backend by module. Actions write, Services read and calculate
resources/js/   React frontend: pages/, features/{area}/, components/app/
routes/         One file per area, grouped by portal
database/       Migrations, factories and seeders
tests/          Pest tests: Feature/{Module}, Arch, Support
scripts/        Backup, restore, deploy and rollback
docs/           Progress, rules, plans and deploy guides
```

## Documentation

| Read                                           | For                                      |
| ---------------------------------------------- | ---------------------------------------- |
| [AGENTS.md](AGENTS.md)                         | Coding and git rules                     |
| [docs/README.md](docs/README.md)               | Progress, phases and frontend waves      |
| [docs/architecture.md](docs/architecture.md)   | Backend modules and dependency direction |
| [docs/frontend-plan.md](docs/frontend-plan.md) | Frontend folders, page rules and waves   |
| [docs/security.md](docs/security.md)           | Security register                        |
| [docs/deploy.md](docs/deploy.md)               | Server setup, deploy and rollback        |
