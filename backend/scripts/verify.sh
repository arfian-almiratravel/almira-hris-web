#!/usr/bin/env bash
# Almira HRIS R1 — local verification pipeline (backend).
#
# Runs every check through the isolated `almira-hris` compose project.
# Safe: only touches the project's own containers/network/volume.
# It does NOT commit, push, deploy, or touch other compose projects.
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
COMPOSE=(docker compose -p almira-hris -f "$ROOT/compose.yaml")
FAILED=()

step() {
    local name="$1"
    shift
    echo
    echo "== $name =="
    if "$@"; then
        echo "[PASS] $name"
    else
        local code=$?
        echo "[FAIL] $name (exit $code)"
        FAILED+=("$name")
    fi
}

echo "[INFO] repo backend: $ROOT"

# Fresh-checkout bootstrap: the compose stack reads backend/.env.
if [ ! -f "$ROOT/.env" ]; then
    echo "[INFO] backend/.env missing; copying backend/.env.example"
    cp "$ROOT/.env.example" "$ROOT/.env"
fi

step "compose config" "${COMPOSE[@]}" config --quiet
step "compose build app" "${COMPOSE[@]}" build app
step "start db" "${COMPOSE[@]}" up -d db
step "composer install" "${COMPOSE[@]}" run --rm app composer install --no-interaction

if ! grep -q '^APP_KEY=base64:' "$ROOT/.env"; then
    step "generate app key" "${COMPOSE[@]}" run --rm app php artisan key:generate --force
fi

# Safe by default: do not drop the development database. Tests use isolated
# SQLite :memory: via phpunit.xml, so no destructive reset is needed here.
step "migrate --seed" "${COMPOSE[@]}" run --rm app php artisan migrate --seed --force
step "artisan test" "${COMPOSE[@]}" run --rm app php artisan test
step "pint --test" "${COMPOSE[@]}" run --rm app vendor/bin/pint --test
step "phpstan" "${COMPOSE[@]}" run --rm app vendor/bin/phpstan analyse --no-progress
step "npm ci" "${COMPOSE[@]}" --profile build run --rm node npm ci
step "npm run build" "${COMPOSE[@]}" --profile build run --rm node npm run build
step "start app" "${COMPOSE[@]}" up -d app

echo
echo "== health check =="
health_ok=0
for _ in $(seq 1 30); do
    if curl -fsS -o /tmp/almira-health.json -w '%{http_code}' http://127.0.0.1:8081/health 2>/dev/null | grep -qx '200'; then
        health_ok=1
        break
    fi
    sleep 1
done
if [ "$health_ok" -eq 1 ] && grep -q '"status":"ok"' /tmp/almira-health.json; then
    echo "[PASS] health check"
else
    echo "[FAIL] health check"
    FAILED+=("health check")
fi

echo
echo "== compose ps =="
"${COMPOSE[@]}" ps

echo
if [ "${#FAILED[@]}" -gt 0 ]; then
    echo "[RESULT] FAIL: ${FAILED[*]}"
    exit 1
fi

echo "[RESULT] PASS — verification pipeline succeeded."
