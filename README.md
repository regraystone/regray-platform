# Regray Platform

The Regray website and client system: Laravel 13, Inertia, React and PostgreSQL. The full guide is [docs/system-documentation.md](docs/system-documentation.md).

There are two ways to run it on your computer. Both use the same `.env` and open at **http://127.0.0.1:8000**, but each has its own database. Run only one at a time, because both use port 8000.

## With Docker (Laravel Sail)

Docker runs the app, PostgreSQL, Redis, live updates and timed work for you. You need Docker Desktop running.

### The first time

```bash
docker compose up -d                                   # builds the app image (about 10–20 minutes the first time)
docker compose exec laravel.test composer install      # the container keeps its own copy of vendor
docker compose exec laravel.test php artisan migrate --seed
```

### Every day

| What                           | Command                                                             |
| ------------------------------ | ------------------------------------------------------------------- |
| Start                          | `docker compose up -d`                                              |
| Stop                           | `docker compose stop`                                               |
| See what is running            | `docker compose ps`                                                 |
| Run an artisan command         | `docker compose exec laravel.test php artisan <command>`            |
| Run the tests                  | `docker compose exec laravel.test php artisan test`                 |
| See the server output          | `docker compose logs -f laravel.test`                               |
| Start the database again empty | `docker compose exec laravel.test php artisan migrate:fresh --seed` |

Shorter, on Windows: `sail.cmd` in this folder. Type `sail` in Command Prompt or `.\sail` in PowerShell, for example `sail artisan migrate`, `sail composer install`, `sail test`, `sail up -d` or `sail stop`. `sail composer run dev` (or `sail dev`) starts everything, with the queue (Horizon) and `npm run dev`.

After `composer.json` changes, run `docker compose exec laravel.test composer install` again, because the container's `vendor` is separate from the one on Windows.

To remove everything Docker made, including its database: `docker compose down -v`.

### How the Docker setup differs from Sail's default

- **Database and Redis:** inside the containers, `compose.yaml` points the app at the `pgsql` and `redis` services, so `.env` can keep `127.0.0.1` for Laragon. The Docker database is also on port **5433** of your computer, for a database tool (user `postgres`, password `password`).
- **Faster pages on Windows:** the app container keeps `vendor` on a Docker volume, and runs PHP's web server with OPcache. Reading the code from the Windows drive on every request made each page take 5 to 10 seconds; it now takes under a second.
- **Live updates and timed work:** the `reverb` service sends new leads and chat messages to open pages at once, and `scheduler` runs the 24-hour reminders. Both use the app's image.
- **Catalog photos:** `public/storage` is a Windows link that Linux cannot follow, so the photos folder is mounted there directly.
- **Website files:** the app uses the built files in `public/build`. Run `npm run dev` or `npm run build` on Windows, not in the container, because `node_modules` was installed for Windows.

## With Laragon

1. Start PostgreSQL from Laragon (Menu → PostgreSQL → Start).
2. In a terminal: `php artisan serve`
3. The first time only: `php artisan migrate --seed`

For live updates, also run `php artisan reverb:start --port=8081` with `REVERB_PORT=8081` in `.env`. Without it the staff pages still refresh once a minute. `php artisan schedule:work` runs the reminders.

When you change the pages in `resources/js`, also run `npm run dev` in a second terminal, then `npm run build` when you are done.

## Signing in

The seeders add a test account: `test@example.com`, password `password`. Emails go out through the mail settings in `.env`; with `MAIL_MAILER=log` they are written to `storage/logs/laravel.log` instead, where you can copy the email verification link.

### Marketing and Sales

Outside production the seeders also add staff accounts, all with the password `password`: `marketing@example.com`, `marketing2@example.com`, `sales@example.com`, `draftsman@example.com`, `accounting@example.com`, `owner@example.com` and a few more. Signing in as Marketing opens `/marketing`, and as Sales `/sales`. The draftsman has the inbox and the calendar. Signing in as the owner opens the approvals at `/owner/approvals`. Accounting opens `/accounting/payments`. The Administrator, `admin@example.com`, opens `/admin/approvals`, with the accounts, roles, catalog, price list, holidays and settings. The owner, Accounting and the Administrator need an authenticator app, so their first sign-in opens the page that sets it up.

With `APP_ENV=local`, `php artisan migrate --seed` also fills the pages with sample leads, inquiries, quotations, visits, chats, payments and refunds. The sample data sends no email. To add it to a database that was seeded without it:

```
docker compose exec laravel.test php artisan db:seed --class=AccountingDemoSeeder
```

### Online payments

Card, GCash, Maya and QR Ph go through PayMongo. Put the test keys of the PayMongo account in `.env` as `PAYMONGO_SECRET_KEY`. PayMongo then has to tell this site about each payment, which needs an address it can reach from the internet:

```
docker compose exec laravel.test php artisan paymongo:webhook https://your-address/webhooks/paymongo
```

Put the secret it prints in `.env` as `PAYMONGO_WEBHOOK_SECRET`. A payment counts only when a message signed with that secret arrives. Without the keys, everything but online payments and refunds works.

Open the site at `http://localhost:8000`, the address in `APP_URL`.

### Google sign-in and maps

- **Continue with Google** needs `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in `.env`. The Google Cloud OAuth client must list `APP_URL` followed by `/auth/google/callback` (for example `http://localhost:8000/auth/google/callback`) as an authorised redirect URI. Without the two keys the Google button is hidden.
- **The Showroom and Contact maps** need `MAPBOX_PUBLIC_TOKEN` (a public `pk.` token). It is built into the page, so run `npm run build` after changing it. Without it the maps show a link to directions.

## Checks

```bash
php artisan test            # tests
vendor/bin/pint --test      # PHP formatting
vendor/bin/phpstan analyse  # PHP static analysis
npm run check               # front-end formatting and lint
npm run types:check         # TypeScript
```
