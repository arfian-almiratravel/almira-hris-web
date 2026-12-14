#!/usr/bin/env bash
#
# Guarded T04 -> ULID upgrade rehearsal.
#
# This script is deliberately not part of PHPUnit. It only ever touches the
# isolated `almira_upgrade_test` database inside the project's own `almira-hris`
# compose project. It refuses any other database name.
#
# Usage (from repo root): bash backend/tests/Integration/Foundation/verify_t04_upgrade.sh

set -euo pipefail

DB_NAME="${ALMIRA_UPGRADE_DB:-almira_upgrade_test}"

if [ "$DB_NAME" != "almira_upgrade_test" ]; then
  echo "REFUSING: this script may only run against almira_upgrade_test (got: $DB_NAME)." >&2
  exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKEND_DIR="$(cd "$SCRIPT_DIR/../../.." && pwd)"
FIXTURE="$SCRIPT_DIR/fixtures/t04_schema.sql"

COMPOSE=(docker compose -p almira-hris -f "$BACKEND_DIR/compose.yaml")

cd "$BACKEND_DIR"

echo "==> Recreating isolated database $DB_NAME"
"${COMPOSE[@]}" exec -T db sh -lc \
  "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysql -uroot -e \"DROP DATABASE IF EXISTS \\\`$DB_NAME\\\`; CREATE DATABASE \\\`$DB_NAME\\\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON \\\`$DB_NAME\\\`.* TO 'almira'@'%'; FLUSH PRIVILEGES;\""

echo "==> Applying simulated T04 schema"
"${COMPOSE[@]}" exec -T db sh -lc \
  'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$0"' "$DB_NAME" < "$FIXTURE"

echo "==> Running forward migrate"
"${COMPOSE[@]}" run --rm app sh -lc "DB_DATABASE=$DB_NAME php artisan migrate --force"

echo "==> Seeding upgraded database"
"${COMPOSE[@]}" run --rm app sh -lc "DB_DATABASE=$DB_NAME php artisan db:seed --force"

echo "==> Rollback T05 batch and re-migrate"
"${COMPOSE[@]}" run --rm app sh -lc "DB_DATABASE=$DB_NAME php artisan migrate:rollback --force"
"${COMPOSE[@]}" run --rm app sh -lc "DB_DATABASE=$DB_NAME php artisan migrate --force"

echo "==> Verifying ULID schema and session FK"
ID_TYPE="$("${COMPOSE[@]}" exec -T db sh -lc \
  'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -N -B "$0" -e "SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '"'"'users'"'"' AND COLUMN_NAME = '"'"'id'"'"';"' "$DB_NAME")"
EXPECTED_ID_TYPE="$(printf 'char\t26\tascii_bin')"

if [ "$ID_TYPE" != "$EXPECTED_ID_TYPE" ]; then
  echo "FAIL: users.id is '$ID_TYPE', expected '$EXPECTED_ID_TYPE'." >&2
  exit 1
fi

SESSION_FK="$("${COMPOSE[@]}" exec -T db sh -lc \
  'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -N -B "$0" -e "SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = '"'"'sessions'"'"' AND REFERENCED_TABLE_NAME = '"'"'users'"'"';"' "$DB_NAME")"

if [ "$SESSION_FK" != "fk_sessions_user" ]; then
  echo "FAIL: sessions user FK is '$SESSION_FK', expected 'fk_sessions_user'." >&2
  exit 1
fi

echo "==> T04 upgrade OK (users.id char(26) ascii_bin, fk_sessions_user present)."
