#!/usr/bin/env bash
# End-to-end smoke test against a running stack (default: local Compose).
# Exits non-zero on the first failed check. No cloud side effects.
set -euo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8080}"
# Locally, tokens come from the dev identity provider. Against Azure, pass
# TOKEN (Items.Read + Items.Write) and READ_TOKEN (Items.Read only).
TOKEN="${TOKEN:-$("$(dirname "$0")/dev-auth.py" token Items.Read Items.Write)}"
READ_TOKEN="${READ_TOKEN:-$("$(dirname "$0")/dev-auth.py" token Items.Read)}"
AUTH=(-H "Authorization: Bearer $TOKEN")
pass=0

check() { # check <description> <expected-status> <curl args...>
  local description="$1" expected="$2"; shift 2
  local status
  status="$(curl -sS -o /tmp/smoke-body.$$ -w '%{http_code}' "$@")"
  if [[ "$status" != "$expected" ]]; then
    echo "FAIL  $description: expected $expected, got $status" >&2
    cat /tmp/smoke-body.$$ >&2; echo >&2
    rm -f /tmp/smoke-body.$$
    exit 1
  fi
  echo "ok    $description ($status)"
  pass=$((pass + 1))
}
body() { cat /tmp/smoke-body.$$; }
trap 'rm -f /tmp/smoke-body.$$' EXIT

check "liveness"            200 "$BASE_URL/healthz"
check "readiness"           200 "$BASE_URL/readyz"
check "no token"            401 "$BASE_URL/v1/items"
check "garbage token"       401 -H 'Authorization: Bearer not.a.token' "$BASE_URL/v1/items"
check "create item"         201 "${AUTH[@]}" -X POST -H 'Content-Type: application/json' \
                                -d '{"name":"smoke test","description":"created by smoke.sh"}' "$BASE_URL/v1/items"
id="$(body | sed -n 's/.*"id":"\([0-9a-f-]\{36\}\)".*/\1/p')"
[[ -n "$id" ]] || { echo "FAIL  could not read id from create response" >&2; exit 1; }
check "get item"            200 "${AUTH[@]}" "$BASE_URL/v1/items/$id"
check "list items"          200 "${AUTH[@]}" "$BASE_URL/v1/items?limit=5"
check "read-only can read"  200 -H "Authorization: Bearer $READ_TOKEN" "$BASE_URL/v1/items/$id"
check "read-only can't write" 403 -H "Authorization: Bearer $READ_TOKEN" -X DELETE "$BASE_URL/v1/items/$id"
check "update item"         200 "${AUTH[@]}" -X PATCH -H 'Content-Type: application/json' -d '{"description":null}' "$BASE_URL/v1/items/$id"
check "validation error"    422 "${AUTH[@]}" -X POST -H 'Content-Type: application/json' -d '{"name":""}' "$BASE_URL/v1/items"
check "wrong content type"  415 "${AUTH[@]}" -X POST -H 'Content-Type: text/plain' -d 'x' "$BASE_URL/v1/items"
check "delete item"         204 "${AUTH[@]}" -X DELETE "$BASE_URL/v1/items/$id"
check "deleted is gone"     404 "${AUTH[@]}" "$BASE_URL/v1/items/$id"
check "unknown route"       404 "$BASE_URL/nope"

# Security headers: present, and each exactly once (app and edge both set some).
headers="$(curl -sS -D - -o /dev/null "$BASE_URL/v1/items")"
for header in X-Content-Type-Options X-Frame-Options Content-Security-Policy Cache-Control; do
  count="$(grep -ci "^$header:" <<<"$headers" || true)"
  [[ "$count" == "1" ]] || { echo "FAIL  header $header appears $count times (expected 1)" >&2; exit 1; }
done
echo "ok    security headers present once each"
pass=$((pass + 1))

echo "smoke: $pass checks passed against $BASE_URL"
