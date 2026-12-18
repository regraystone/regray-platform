# Regray Platform

The Regray website and client system: Laravel 13, Inertia, React and PostgreSQL. The full guide is [docs/system-documentation.md](docs/system-documentation.md).

There are two ways to run it on your computer. Both use the same `.env` and open at **http://127.0.0.1:8000**, but each has its own database. Run only one at a time, because both use port 8000.

## With Docker (Laravel Sail)

Docker runs the app, PostgreSQL and Redis for you. You need Docker Desktop running.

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

After `composer.json` changes, run `docker compose exec laravel.test composer install` again, because the container's `vendor` is separate from the one on Windows.

To remove everything Docker made, including its database: `docker compose down -v`.

### How the Docker setup differs from Sail's default

- **Database and Redis:** inside the containers, `compose.yaml` points the app at the `pgsql` and `redis` services, so `.env` can keep `127.0.0.1` for Laragon. The Docker database is also on port **5433** of your computer, for a database tool (user `postgres`, password `password`).
- **Faster pages on Windows:** the app container keeps `vendor` on a Docker volume, and runs PHP's web server with OPcache. Reading the code from the Windows drive on every request made each page take 5 to 10 seconds; it now takes under a second.
- **Catalog photos:** `public/storage` is a Windows link that Linux cannot follow, so the photos folder is mounted there directly.
- **Website files:** the app uses the built files in `public/build`. Run `npm run dev` or `npm run build` on Windows, not in the container, because `node_modules` was installed for Windows.

## With Laragon

1. Start PostgreSQL from Laragon (Menu → PostgreSQL → Start).
2. In a terminal: `php artisan serve`
3. The first time only: `php artisan migrate --seed`

When you change the pages in `resources/js`, also run `npm run dev` in a second terminal, then `npm run build` when you are done.

## Signing in

The seeders add a test account: `test@example.com`, password `password`. Emails are not sent yet: they are written to `storage/logs/laravel.log`, where you can copy the email verification link.

## Checks

```bash
php artisan test            # tests
vendor/bin/pint --test      # PHP formatting
vendor/bin/phpstan analyse  # PHP static analysis
npm run check               # front-end formatting and lint
npm run types:check         # TypeScript
```
