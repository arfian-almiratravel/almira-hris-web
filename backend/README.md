# Backend — Almira HRIS Web R1

Laravel 13 application (PHP 8.4, MySQL 8.4, Blade, Vite/Node 24) for the first
web release. This is the T04 scaffold: framework, local container stack, health
endpoint, and verification pipeline. Domain features (identity, employee,
attendance, leave, approval) are **not** implemented here yet; they start at T05.

## Toolchain (approved in A02)

| Component | Version |
|---|---|
| Laravel | 13.x |
| PHP | 8.4 (`serversideup/php:8.4-cli` base) |
| Composer | 2.11.x |
| MySQL | 8.4 LTS (`mysql:8.4`) |
| Node | 24 LTS (`node:24-bookworm-slim`) |
| Queue/cache/session | database |
| Dev web server | `php artisan serve` on `127.0.0.1:8081` |

## First-time setup

```bash
cp backend/.env.example backend/.env      # then replace local DB placeholders
docker compose -p almira-hris -f backend/compose.yaml build app
docker compose -p almira-hris -f backend/compose.yaml up -d db
docker compose -p almira-hris -f backend/compose.yaml run --rm app composer install
docker compose -p almira-hris -f backend/compose.yaml run --rm app php artisan key:generate
docker compose -p almira-hris -f backend/compose.yaml run --rm app php artisan migrate --seed
docker compose -p almira-hris -f backend/compose.yaml --profile build run --rm node npm ci
docker compose -p almira-hris -f backend/compose.yaml --profile build run --rm node npm run build
docker compose -p almira-hris -f backend/compose.yaml up -d app
```

The base image entrypoint dispatches `php`, `composer`, and `vendor/bin/*`
commands directly, so no `--entrypoint` override is needed.

> **Warning:** `php artisan migrate:fresh --seed` drops and recreates the
> development database. Use it only when you intend to wipe local dev data.

Open `http://127.0.0.1:8081`. The liveness probe is `GET /health` and returns
`{"status":"ok"}`.

Mailpit is optional and only starts with the `mail` profile:

```bash
docker compose -p almira-hris -f backend/compose.yaml --profile mail up -d mailpit
```

## Verification

`backend/scripts/verify.sh` runs compose validation, dependency install,
`migrate:fresh --seed`, tests, Pint, PHPStan, `npm ci`, asset build, and the
health check against the isolated `almira-hris` project.

```bash
bash backend/scripts/verify.sh
```

Do not use `docker compose down` for other projects, and never point this stack
at the `wadesk`/`hrmgo` containers, volumes, or networks.

## Layout notes

- `compose.yaml` keeps the project name `almira-hris` (no explicit
  `container_name`), publishes app on `127.0.0.1:8081` and MySQL on
  `127.0.0.1:3307` (optional GUI access).
- The `app` service runs as `${ALMIRA_UID:-1000}:${ALMIRA_GID:-1000}` because
  the WSL bind mount only allows its owner to chmod/extract archives; export
  both variables if the host user ID differs.
- `.env` is local-only and ignored; `.env.example` contains placeholders only.
  Replace `DB_PASSWORD`/`DB_ROOT_PASSWORD` before the first run; never reuse
  those values in production.
- Framework and health tests use SQLite `:memory:` from `phpunit.xml`; the base
  image provides `pdo_sqlite`. MySQL-backed integration tests are added in
  T05/T10. `migrate:fresh --seed` is already proven against MySQL 8.4.
- The `node` service is behind the `build` profile, so use
  `--profile build run --rm node ...` for npm commands.
- `/health` is registered outside the `web` middleware group (`routes/health.php`
  via `bootstrap/app.php`), so it sets no session/CSRF cookies and does not use
  the database.
- PHPStan baseline is **level 5** (`phpstan.neon`, Larastan); Pint uses the
  Laravel preset.
- Image tags such as `mysql:8.4`, `node:24-bookworm-slim`, and
  `axllent/mailpit:latest` remain mutable for local dev; pinning is a future
  operational decision.
- Domain migrations and models are intentionally absent until T05.
