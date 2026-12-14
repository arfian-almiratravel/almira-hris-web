# MySQL integration tests (T05 foundation)

These tests prove MySQL-specific behaviour that SQLite cannot: ULID `CHAR(26)`
columns, tenant-scoped unique keys, and composite foreign keys.

## One-time test database setup

The suite refuses to run unless the default connection is `mysql` and the
database is exactly `almira_test`. It never touches the development `almira`
database.

Create the dedicated database once from the project DB container:

```powershell
docker compose -p almira-hris -f backend/compose.yaml exec -T db sh -lc \
  'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "CREATE DATABASE IF NOT EXISTS almira_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON almira_test.* TO '\''almira'\''@'\''%'\''; FLUSH PRIVILEGES;"'
```

## T04 → ULID upgrade rehearsal

The forward migration `2026_12_12_000000_upgrade_t04_users_to_ulid` upgrades a
T04 bigint identity schema in place. It no-ops on a fresh ULID database. If the
old `users` table contains rows it aborts with a clear message; T04 had no auth,
so a non-empty non-production database must be reset with
`php artisan migrate:fresh --seed`.

A guarded rehearsal script simulates T04 in the isolated `almira_upgrade_test`
database (never `almira` or `almira_test`):

```powershell
bash backend/tests/Integration/Foundation/verify_t04_upgrade.sh
```

It recreates the isolated DB, applies `fixtures/t04_schema.sql`, runs
`migrate`, seeds, rolls back the T05 batch, re-migrates, and verifies
`users.id char(26) ascii_bin` plus `fk_sessions_user`.

## Run

```powershell
docker compose -p almira-hris -f backend/compose.yaml run --rm app \
  ./vendor/bin/phpunit --configuration=phpunit.mysql.xml
```

`artisan test --configuration=...` is ignored by this framework's Collision
TestCommand (it hardcodes `phpunit.xml`), so the direct PHPUnit binary is used.

`phpunit.mysql.xml` forces `DB_CONNECTION=mysql` and `DB_DATABASE=almira_test`.
Host, port, user, and password are inherited from the container env file, so no
secret is committed to the XML file.

Feature tests under `tests/Feature/Foundation` run on isolated SQLite `:memory:`
via `FoundationTestCase`; they must not be used as proof for MySQL constraints.
