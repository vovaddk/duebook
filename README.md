# Duebook

[![CI](https://github.com/vovaddk/duebook/actions/workflows/ci.yml/badge.svg)](https://github.com/vovaddk/duebook/actions/workflows/ci.yml)

Invoices, payments and customer debt for small businesses. Built with Laravel 13, Inertia 3, React 19 and TypeScript, in English and Ukrainian.

![Debts by customer and by age](docs/screenshots/debts.png)

> **This is a portfolio project, not accounting software.** Tax is a plain percentage per line. There are no VAT returns, e-invoicing, exchange rates or country rules. Do not run a real business on it. Every company, person and account number in the demo data is made up.

## What it does

- **Invoices** with lines, a discount, tax per line and numbers without gaps. An issued invoice cannot be edited: mistakes are fixed with a credit note for all or part of it.
- **Payments**: partial payments, overpayments kept as customer credit, refunds, and marking a payment as a mistake without deleting it.
- **Debt by age**, per customer and for the whole company.
- **Bank statements** from CSV. Duebook suggests which invoice a payment is for and says why. A person confirms.
- **Reminders** by email before and after the due date.
- **PDF** in the customer's language, and links for customers that expire and can be withdrawn.
- **Several companies** in one installation, with owner, accountant and viewer roles, and an activity log.

| | |
|---|---|
| ![An invoice with its payments and customer links](docs/screenshots/invoice.png) | ![A bank statement with suggested invoices](docs/screenshots/bank.png) |
| ![Editing a draft](docs/screenshots/draft.png) | ![Sign-in page](docs/screenshots/sign-in.png) |

## Run it

You need PHP 8.4 or newer with `intl`, `mbstring` and `pdo_sqlite`, Composer, and Node 22 or newer.

```sh
composer setup   # installs everything, creates a SQLite database with demo data, builds the frontend
composer dev     # web server, queue worker, scheduler and Vite
```

Open http://localhost:8000 and sign in. The password is `password` for everyone.

| Account | Kestrel Print (EUR) | Майстерня «Дуб» (UAH) | Language |
|---|---|---|---|
| `owner@duebook.test` | owner | viewer | English |
| `accountant@duebook.test` | accountant | owner | Ukrainian |
| `viewer@duebook.test` | viewer | no access | English |

Emails are written to `storage/logs/laravel.log` and go nowhere else. To try the bank import, upload `storage/app/demo-statement.csv`, which the demo data creates.

## How the difficult parts work

### Money

Amounts are integers in minor units, quantities are thousandths, rates are hundredths of a percent. There are no floats, and the browser never computes money: the form asks the server for totals.

The rounding rule lives in one class, [`InvoiceCalculator`](app/Services/InvoiceCalculator.php):

1. Each line is quantity × price, rounded to a minor unit.
2. The discount is computed once from the subtotal, then split across the lines by largest remainder, so the parts always add up to the whole.
3. Tax is computed once per rate, from the sum of the discounted lines with that rate.

Halves are rounded away from zero. Several credit notes for one invoice always add up to exactly the invoice, however the quantities are divided.

### Debt is computed, not stored

There is no balance column that could drift. What is left to pay is always `total − credit notes − allocations`. Payments and allocations are append-only: database triggers refuse to change or delete them, so a refund or a correction is a new row. `php artisan ledger:check` runs every night and checks that everything still adds up.

### Two requests at the same time

- **Numbers.** The counter row is locked in the same transaction that issues the invoice. A rollback returns the number, so there are no gaps and no repeats.
- **Double payment.** Each form carries a key. The key is saved in the same transaction as the payment, so a repeated request returns the first payment instead of creating another. The same key with different data is refused.
- **Order of locks.** Every money operation locks the customer first, so two operations wait for each other instead of deadlocking.

[`tests/Concurrency`](tests/Concurrency/ConcurrencyTest.php) starts six PHP processes against PostgreSQL and releases them at the same instant. Each lock was also removed in turn to check that a test fails without it.

### One company never sees another

1. The company comes from the address, and people outside it get 404, the same as for a company that does not exist.
2. Every query is limited to the current company. If no company is set, the query throws instead of returning everything.
3. Foreign keys include the company, so the database itself refuses an invoice that points to another company's customer.

Roles are checked by policies on the server. The interface only hides what would be refused anyway.

### Reminders

A unique row per invoice and stage means that planning twice sends once. A worker claims the row before sending and marks it after. If the worker dies in between, nobody can know whether the email left. The reminder then becomes "not certain" and waits for a person, because chasing a customer twice is worse than asking someone to look.

A later stage replaces an earlier one that is still waiting. If the queue stood still for two weeks, the customer gets one email, not three.

## Tests

```sh
composer test          # unit and feature tests on SQLite; the concurrency tests are skipped
composer lint:check    # Pint
composer types:check   # Larastan, level 8
npm run lint           # ESLint with accessibility rules
npm run types:check
npm run format:check
npx playwright install --only-shell chromium
npm run e2e            # browser tests and axe, on a database of their own
```

The concurrency tests need an empty PostgreSQL database, which they wipe:

```sh
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_DATABASE=duebook_test DB_USERNAME=duebook DB_PASSWORD=duebook REQUIRE_POSTGRES=1 vendor/bin/pest
```

CI runs all of this. The PHP tests run on both databases, and there `REQUIRE_POSTGRES` turns a missing PostgreSQL into a failure rather than a skipped test.

## What was not checked, and known limits

- Emails were only written to a log. No real mail server was used. If one accepts a message and the connection breaks before it answers, the retry can send the reminder twice.
- Accessibility was checked with axe on 26 pages, most of them at three widths, plus keyboard focus in dialogs, in forms and after a button disappears. No screen reader was used.
- Only Chromium was tested.
- There was no load test and no outside security audit.
- The bank import understands CSV with recognisable English or Ukrainian column names. It was tested on made-up files, not on exports from real banks.
- PostgreSQL has a few checks that SQLite does not: on amounts, and against emptying or replacing ledger rows. SQLite is meant for trying the project out.
- One company works in one currency. Two-factor sign-in and email address confirmation are not included.

## Licence

[MIT](LICENSE)
