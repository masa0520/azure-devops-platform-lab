#!/usr/bin/env bash
# End-to-end tracing check against the running stack: sends a request with a
# known W3C traceparent, then asks Jaeger for that trace and verifies that
#   1. the API's server span continues the caller's trace (correct parent),
#   2. the database span is a child of the server span.
# The item it creates is deleted again on exit. No cloud side effects.
set -euo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8080}"
JAEGER_URL="${JAEGER_URL:-http://127.0.0.1:16686}"
TIMEOUT_SECONDS="${TIMEOUT_SECONDS:-20}"
TOKEN="${TOKEN:-$("$(dirname "$0")/dev-auth.py" token Items.Write)}"

trace_id="$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')"
parent_span_id="$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n')"
traceparent="00-${trace_id}-${parent_span_id}-01"

body_file="$(mktemp)"
item_id=""
cleanup() { # delete the item this check created, whatever the outcome
  if [[ -n "$item_id" ]]; then
    curl -sS -o /dev/null -X DELETE -H "Authorization: Bearer ${TOKEN}" "${BASE_URL}/v1/items/${item_id}" || true
  fi
  rm -f "$body_file"
}
trap cleanup EXIT

status="$(curl -sS -o "$body_file" -w '%{http_code}' -X POST \
  -H 'Content-Type: application/json' -H "traceparent: ${traceparent}" \
  -H "Authorization: Bearer ${TOKEN}" \
  -d '{"name":"trace-check"}' "${BASE_URL}/v1/items")"
[[ "$status" == "201" ]] || { echo "FAIL  create returned $status" >&2; exit 1; }
item_id="$(sed -n 's/.*"id":"\([0-9a-f-]\{36\}\)".*/\1/p' "$body_file")"
# The API always returns the new item's UUID; if it cannot be read, the
# response contract is broken and the item cannot be cleaned up: fail.
[[ -n "$item_id" ]] || { echo "FAIL  created an item but could not read its id (left behind)" >&2; exit 1; }
echo "ok    request sent (trace ${trace_id})"

deadline=$((SECONDS + TIMEOUT_SECONDS))
while :; do
  body="$(curl -sS "${JAEGER_URL}/api/traces/${trace_id}" || true)"
  if python3 - "$body" "$parent_span_id" <<'PY'
import json, sys
body, parent = sys.argv[1], sys.argv[2]
try:
    spans = json.loads(body)["data"][0]["spans"]
except (ValueError, KeyError, IndexError, TypeError):
    sys.exit(1)  # not there yet
by_name = {s["operationName"]: s for s in spans}
server, insert = by_name.get("POST /v1/items"), by_name.get("INSERT items")
if server is None or insert is None:
    sys.exit(1)  # spans still arriving
parent_of = lambda s: [r["spanID"] for r in s["references"] if r["refType"] == "CHILD_OF"]
errors = []
if parent_of(server) != [parent]:
    errors.append(f"server span parent {parent_of(server)} != caller span {parent}")
if parent_of(insert) != [server["spanID"]]:
    errors.append("INSERT span is not a child of the server span")
if errors:
    print("FAIL  " + "; ".join(errors), file=sys.stderr)
    sys.exit(2)
print(f"ok    server span 'POST /v1/items' -> child 'INSERT items' ({len(spans)} spans)")
PY
  then
    exit 0
  else
    rc=$?
    [[ $rc -eq 2 ]] && exit 1
  fi
  if (( SECONDS >= deadline )); then
    echo "FAIL  trace ${trace_id} not complete in Jaeger after ${TIMEOUT_SECONDS}s" >&2
    exit 1
  fi
  sleep 1
done
