# financly-php

Financly is a bilingual (Arabic RTL and English) finance app for individuals, families and small businesses, built on Laravel. Every money movement is posted as a double-entry journal entry, so balances, statements and the trial balance always agree.

This repository is the **PHP edition** (Laravel and Livewire). The same app also has a Rust edition and an Expo mobile client. Those live in their own folders and talk to this one through the versioned API.

## Features

- **Workspaces**: personal, family and business workspaces, each with its own accounts, base currency and members. A user can belong to several and switch between them.
- **Members and roles**: invite people by email and give each a role, for example owner, accountant, family member, business manager or read-only.
- **Money accounts**: cash, bank, e-wallet, card and savings accounts, with opening balances, archive and restore.
- **Transactions**: expenses, income and transfers, with categories, parties (people and organizations), receipt attachments, filters, search and CSV export.
- **Search by meaning**: transaction search understands finance concepts through a built-in dictionary, with no external service. It can use an OpenAI-compatible embeddings endpoint instead.
- **Debts and installments**: money owed to you or by you, split into installment schedules with interest, partial or early payments, forgiveness and write-off, a follow-up history, and a statement (with CSV export) for each party.
- **Recurring transactions**: rules that record transactions automatically or queue them for confirmation.
- **Multi-currency**: exact money arithmetic with `brick/money`, and exchange rates fetched automatically every three hours.
- **Ledger**: journal entries, chart of accounts, trial balance and accounting periods.
- **Audit log** of the changes in each workspace.
- **Dashboard** with balances, income, spending and debts.
- **Security**: email verification and two-factor authentication (TOTP and recovery codes) through Laravel Fortify.
- **Appearance**: Arabic and English, light and dark themes, phone and desktop layouts.

## Tech stack

| Area | Choice |
| --- | --- |
| Language | PHP 8.5 (8.3 minimum) |
| Framework | Laravel 13, Livewire 4, Tailwind CSS 4, Vite |
| Auth | Laravel Fortify for the web, Laravel Sanctum for API tokens |
| Permissions | spatie/laravel-permission |
| Money | brick/money |
| Server | PHP-FPM, or Laravel Octane |
| Database | PostgreSQL in development; SQLite for a quick start and for the test suite |
| Tests | Pest 5, plus Pest browser tests (Playwright) |

## Requirements

- PHP 8.3 or newer with the usual Laravel extensions (`pdo_pgsql` or `pdo_sqlite`, `mbstring`, `bcmath`, `intl`)
- Composer 2
- Node.js 22 or newer, with npm
- PostgreSQL (recommended) or SQLite

## Getting started

```bash
git clone https://github.com/baraasamy/financly-php.git
cd financly-php
composer setup
```

`composer setup` installs the PHP and JavaScript dependencies, creates `.env` from `.env.example`, generates the app key, runs the migrations and builds the frontend.

Then seed the reference data (currencies, roles and permissions). When `APP_ENV=local`, this also creates demo users and workspaces:

```bash
php artisan db:seed
```

Start the development processes (the app server, a queue listener, Pail logs and Vite) together:

```bash
composer dev
```

### Demo users

When `APP_ENV=local`, the seeder creates these users. They all use the password `password`:

| Email | Access |
| --- | --- |
| `owner@financly.test` | Owner of a personal, a family and a business workspace |
| `accountant@financly.test` | Accountant in the business workspace |
| `viewer@financly.test` | Read-only in the business workspace, family member in the family workspace |

### Using PostgreSQL

Set the database in `.env`, then run `php artisan migrate --seed`:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=financly
DB_USERNAME=root
DB_PASSWORD=
```

## Configuration

Besides the standard Laravel settings, `.env` has these Financly settings:

| Variable | Default | Purpose |
| --- | --- | --- |
| `APP_LOCALE` | `ar` | Default language (`ar` or `en`) |
| `FINANCLY_TIMEZONE` | `Africa/Cairo` | Time zone for scheduled jobs and dates |
| `EXCHANGE_RATES_URL` | `https://open.er-api.com/v6/latest/USD` | Source of the automatic exchange rates |
| `SEMANTIC_SEARCH_ENABLED` | `true` | Turns search by meaning on or off |
| `SEMANTIC_SEARCH_URL` | empty | Empty uses the built-in dictionary; set it to an OpenAI-compatible embeddings endpoint to use a model |
| `SEMANTIC_SEARCH_MODEL` | `bge-m3` | Model name sent to that endpoint |
| `SEMANTIC_SEARCH_MIN_SIMILARITY` | `0.5` | Minimum similarity for a search match |

## Scheduled jobs

Run the scheduler in production with a cron entry for `php artisan schedule:run`, or locally with `php artisan schedule:work`. A queue worker must also be running (`php artisan queue:work`; `composer dev` starts one).

| Command | When | What it does |
| --- | --- | --- |
| `financly:sync-exchange-rates` | Every 3 hours | Fetches the latest exchange rates and saves today's automatic rates for every workspace |
| `financly:run-recurring` | Daily at 05:00 | Records, or queues for confirmation, every recurring transaction that is due. Safe to run more than once a day |
| `financly:embed-transactions` | Daily at 04:00 | Updates the search index for transactions whose text is new or changed |

## API

The mobile app and other clients use a versioned JSON API under `/api/v1`, authenticated with Sanctum bearer tokens.

Get a token:

```http
POST /api/v1/auth/token
Content-Type: application/json
Accept: application/json

{ "email": "owner@financly.test", "password": "password", "device_name": "my-phone" }
```

If the user has two-factor authentication on, also send `code` (or `recovery_code`). Send the token as `Authorization: Bearer <token>` on every request. `DELETE /api/v1/auth/token` revokes it.

`GET /api/v1/me` returns the signed-in user. Everything else is under `/api/v1/workspaces/{workspace}`:

| Resource | Endpoints |
| --- | --- |
| Workspace | `GET /` |
| Dashboard | `GET /dashboard` |
| Money accounts | `GET`, `POST /money-accounts`; `PATCH /money-accounts/{id}`; `POST /money-accounts/{id}/archive` and `/restore` |
| Transactions | `GET`, `POST /transactions`; `GET`, `PATCH`, `DELETE /transactions/{id}`; `POST /transactions/{id}/attachments` |
| Attachments | `GET`, `DELETE /attachments/{id}` |
| Categories | `GET`, `POST /categories` |
| Parties | `GET /parties`; `GET /parties/{id}/statement` |
| Debts | `GET`, `POST /debts`; `GET /debts/{id}`; `POST /debts/{id}/payments` and `/follow-ups`; `DELETE /debt-payments/{id}` |
| Exchange rates | `GET /exchange-rates` |

Run `php artisan route:list --path=api` for the full list.

## Tests

```bash
php artisan test --compact                                # unit and feature tests (SQLite in memory)
php artisan test --compact tests/Feature/Debts            # one folder
php artisan test --compact --filter="some test name"      # one test
php artisan test --compact tests/Browser                  # browser tests (first run: npx playwright install)
composer test:pgsql                                       # the whole suite on PostgreSQL (database financly_testing)
```

`tests/Contract` holds the parity tests between the PHP and Rust editions. They are left out of the default run; run them with `php artisan test --group=contract` when both editions are available.

Format PHP code with Laravel Pint before committing:

```bash
vendor/bin/pint
```

## Project structure

```text
app/
  Actions/      One class per business action (create a transaction, record a debt payment, ...)
  Ledger/       Double-entry posting, chart of accounts, trial balance and posting rules
  Livewire/     The web screens (dashboard, transactions, debts, ledger, settings, ...)
  Http/         API controllers, form requests and resources (Api/V1)
  Models/       Eloquent models
  Enums/        Domain enums (transaction kinds, interest methods, account kinds, ...)
  Support/      Money, finance math, search and workspace helpers
  Console/      Artisan commands (scheduled jobs and benchmark tools)
database/       Migrations, factories and seeders
lang/           Arabic and English translations
resources/      Blade views, CSS, JavaScript and the search dictionary
routes/         web.php (screens), api.php (API v1), console.php (schedule)
tests/          Unit, Feature, Browser and Contract tests
```

## Other editions

- **Rust edition**: the same app on Laravel for Rust, kept at parity with this one by the contract tests.
- **Mobile app**: an Expo (React Native) client that uses `/api/v1`.

Both live outside this repository. The benchmark command (`financly:benchmark`) and the contract tests expect the Rust edition in a sibling folder named `rust`.
