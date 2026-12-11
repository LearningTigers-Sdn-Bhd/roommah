<div align="center">

# Roommah

**Property management for Airbnb-style stays: homestays, villas and short-term rentals.**

Bookings, billing, channels, owners and guest self check-in in one system. Built for Malaysia first.

![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-18-4169E1?logo=postgresql&logoColor=white)
![Inertia](https://img.shields.io/badge/Inertia-3-9553E9?logo=inertia&logoColor=white)
![React](https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black)
![Tailwind CSS](https://img.shields.io/badge/Tailwind%20CSS-4-06B6D4?logo=tailwindcss&logoColor=white)

</div>

## Status

Early development. Only the Laravel starter kit runs today. The backend is built in phases; see [progress](docs/README.md#phases).

## Features

| Area         | Planned                                                              |
| ------------ | -------------------------------------------------------------------- |
| Front office | Reservations, stay view, check-in and check-out, housekeeping        |
| Money        | Folios, payments, taxes, night audit, reports, e-invoice             |
| Selling      | Rates, channel manager, booking engine, packages                     |
| Guests       | Profiles, registration cards, door PINs, self check-in, AI assistant |
| Partners     | Unit owners and statements, companies on credit                      |
| Resort       | Meals, boats and transfers, facilities, events                       |

## Setup

You need PHP 8.5, Composer, Node.js 22 or newer, and PostgreSQL 18.

1. Create the database.

    ```bash
    createdb dev_db_roommah
    ```

2. Create your environment file.

    ```bash
    cp .env.example .env
    ```

3. In `.env`, set these. Use your own database user and password.

    ```dotenv
    APP_NAME=Roommah
    DB_CONNECTION=pgsql
    DB_HOST=127.0.0.1
    DB_PORT=5432
    DB_DATABASE=dev_db_roommah
    DB_USERNAME=postgres
    DB_PASSWORD=
    ```

4. Install, migrate and build.

    ```bash
    composer setup
    ```

5. Start the app, then open [localhost:8000](http://localhost:8000).

    ```bash
    composer dev
    ```

## Commands

| Task                                    | Command                     |
| --------------------------------------- | --------------------------- |
| Start everything                        | `composer dev`              |
| Format PHP                              | `composer lint`             |
| Format check, static analysis and tests | `composer test`             |
| Everything CI runs                      | `composer ci:check`         |
| Fix frontend lint and format            | `npm run check:fix`         |
| Set up AI agent tools and skills        | `php artisan boost:install` |

Run `composer ci:check` before you push.

## Project layout

```text
app/          Backend, grouped by module: Actions write, Services read
database/     Migrations, factories, seeders
docs/         Plan, rules and phases
resources/js/ React frontend
routes/       One file per area
tests/        Pest tests
```

## Documentation

| Read                                         | For                                    |
| -------------------------------------------- | -------------------------------------- |
| [AGENTS.md](AGENTS.md)                       | Coding rules, for people and AI agents |
| [docs/README.md](docs/README.md)             | Phases and how the work runs           |
| [docs/architecture.md](docs/architecture.md) | Folder structure and modules           |
