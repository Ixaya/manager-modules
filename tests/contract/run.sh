#!/usr/bin/env bash
#
# Contract gate of the Atenda v1 API, end to end:
#
#   1. applies the contract fixture to a database already migrated by Manager
#      (framework migrations + the atenda_* migrations);
#   2. mints the API keys the suite needs (a tenant member, and a caller with no
#      tenant for the 403 case) through the scaffolding controller;
#   3. serves the consumer project and runs the suite, which validates every
#      documented operation against docs/api/atenda-v1/openapi.yaml.
#
# Required: APP = a Manager consumer project with the atenda_* modules linked in
#   application/modules (tools/ci-consumer-project.sh builds one in CI).
# Optional: PHP (default: php), PGPORT/PGUSER/DBNAME, PORT, PGBIN.
#
#   APP=/tmp/consumer PGPORT=5432 PGUSER=manager DBNAME=manager_test bash tests/contract/run.sh
set -uo pipefail

# psql and everything the suite starts take the database password from the
# environment. The workflow's PostgreSQL service requires one; a local cluster
# with trust auth leaves DB_PASS empty and this exports an empty value, which is
# what it had before.
export PGPASSWORD="${PGPASSWORD:-${DB_PASS:-}}"

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP="${APP:?APP must be a Manager consumer project with the modules linked}"
PHP="${PHP:-php}"
PGBIN="${PGBIN:-/usr/lib/postgresql/18/bin}"
PGPORT="${PGPORT:-5432}"
PGUSER="${PGUSER:-manager}"
DBNAME="${DBNAME:-manager_test}"
PORT="${PORT:-8097}"

PSQL=("$PGBIN/psql" -h 127.0.0.1 -p "$PGPORT" -U "$PGUSER" -d "$DBNAME" -v ON_ERROR_STOP=1 -q)

echo "== 1. fixture"
"${PSQL[@]}" -f "$HERE/fixture.sql" || { echo "fixture failed"; exit 3; }
echo "fixture applied to $DBNAME"

echo "== 2. API keys (framework users of the fixture tenant)"
mkdir -p "$APP/application/modules"
ln -sfn "$HERE/app/application/modules/contract_fixture" "$APP/application/modules/contract_fixture"
cd "$APP"
REQUEST_METHOD=GET "$PHP" -f public/index.php contract_fixture/seed > "$HERE/.keys" 2>&1 || {
    echo "could not mint the contract keys:"; cat "$HERE/.keys"; exit 3; }
API_KEY="$(grep '^CONTRACT_API_KEY=' "$HERE/.keys" | cut -d= -f2 | tr -d '[:space:]')"
API_KEY_NO_TENANT="$(grep '^CONTRACT_API_KEY_NO_TENANT=' "$HERE/.keys" | cut -d= -f2 | tr -d '[:space:]')"
[[ -n "$API_KEY" ]] || { echo "no tenant key"; cat "$HERE/.keys"; exit 3; }
echo "keys minted (redacted on purpose: this log is pasted in cards)"

echo "== 3. serve the app on 127.0.0.1:$PORT"
cd "$APP/public"
REQUEST_METHOD=GET "$PHP" -S "127.0.0.1:$PORT" -t . index.php > "$HERE/.server.log" 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null' EXIT
for _ in $(seq 1 60); do curl -s -o /dev/null "http://127.0.0.1:$PORT/" && break; sleep 0.25; done

echo "== 4. the suite"
ATENDA_BASE_URL="http://127.0.0.1:$PORT" \
ATENDA_API_KEY="$API_KEY" \
ATENDA_API_KEY_NO_TENANT="$API_KEY_NO_TENANT" \
    node "$HERE/run.mjs"
exit $?
