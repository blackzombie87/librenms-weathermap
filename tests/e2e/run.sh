#!/usr/bin/env bash
# End-to-end checks against the LibreNMS test VM (WP-11). Usage: tests/e2e/run.sh [host]
#   host default: $WM_VM_HOST;  WM_E2E_LABEL names the configuration in the output.
# Requires: key-based `ssh root@host`, curl, python3 (local; json parsing only).
# Credentials: the LibreNMS test admin is read from /root/.wm-e2e.env ON THE VM at run time (never printed,
# never written locally except in a mode-600 temp curl config that is deleted right after login).
# Prints PASS/FAIL per check; exits non-zero if any check failed.
set -uo pipefail

HOST="${1:-${WM_VM_HOST:?set WM_VM_HOST or pass the host as argument}}"
LABEL="${WM_E2E_LABEL:-default}"
BASE="http://${HOST}"
SSH=(ssh -o BatchMode=yes -o ConnectTimeout=10 "root@${HOST}")
TMP="$(mktemp -d)"; chmod 700 "$TMP"
trap 'rm -rf "$TMP"' EXIT
JAR="$TMP/cookies"
FAILS=0

pass() { printf 'PASS  %s\n' "$1"; }
fail() { printf 'FAIL  %s\n' "$1"; [ -n "${2:-}" ] && printf '        %s\n' "$2"; FAILS=$((FAILS + 1)); }
check() { # name, expected, actual
  if [ "$2" = "$3" ]; then pass "$1"; else fail "$1" "expected '$2', got '$3'"; fi
}
# runs "$*" as user lnms in the LibreNMS dir; base64 avoids nested quoting
as_ln() { local b; b="$(printf '%s' "$*" | base64 | tr -d '\n')"; "${SSH[@]}" "su - lnms -s /bin/bash -c \"cd /opt/librenms && \$(echo $b | base64 -d)\""; }
code() { curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -c "$JAR" "$@"; }
sql() { "${SSH[@]}" "mysql -N librenms -e \"$1\"" 2>/dev/null; }

echo "== weathermap E2E on ${HOST} (configuration: ${LABEL}) =="

# --- environment facts ---------------------------------------------------------------------------------------------
as_ln "./lnms --version" 2>/dev/null | sed 's/^/INFO  /'
as_ln "php -r 'echo \"PHP \",PHP_VERSION,\"\\n\";'" | sed 's/^/INFO  /'
echo "INFO  rrd.backend=$(as_ln './lnms config:get rrd.backend' 2>/dev/null) rrdcached='$(as_ln './lnms config:get rrdcached' 2>/dev/null)'"

# --- login ---------------------------------------------------------------------------------------------------------
# curl reads user/password from a temp config built from the VM file, so nothing is echoed or put on a command line
( umask 077; "${SSH[@]}" 'set -a; . /root/.wm-e2e.env; set +a; printf "data-urlencode = \"username=%s\"\ndata-urlencode = \"password=%s\"\n" "$WM_E2E_USER" "$WM_E2E_PASS"' > "$TMP/login.cfg" )
if [ ! -s "$TMP/login.cfg" ]; then fail "read test credentials from the VM (/root/.wm-e2e.env)"; exit 1; fi

TOKEN="$(curl -s -c "$JAR" -b "$JAR" "$BASE/login" | python3 -c 'import re,sys; m=re.search(r"name=\"_token\"[^>]*value=\"([^\"]+)\"", sys.stdin.read()); print(m.group(1) if m else "")')"
[ -n "$TOKEN" ] && pass "login page served with CSRF token" || fail "login page served with CSRF token"
LOGIN_CODE="$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -c "$JAR" -K "$TMP/login.cfg" --data-urlencode "_token=$TOKEN" "$BASE/login")"
case "$LOGIN_CODE" in 302) pass "login (HTTP 302)";; *) fail "login" "HTTP $LOGIN_CODE";; esac
rm -f "$TMP/login.cfg"

# --- fixture ---------------------------------------------------------------------------------------------------------
MAP_ID="$(sql "select id from weathermap_maps where configfile='wm-e2e.conf'")"
if [ -z "$MAP_ID" ]; then
  as_ln "./lnms weathermap:generate" >/dev/null 2>&1
  MAP_ID="$(sql "select id from weathermap_maps where configfile='wm-e2e.conf'")"
fi
if [ -n "$MAP_ID" ]; then pass "fixture map known to the plugin (id $MAP_ID)"; else fail "fixture map known to the plugin (run dev/seed-testvm.sh)"; exit 1; fi

# --- generate (CLI) --------------------------------------------------------------------------------------------------
OUT="$(as_ln './lnms weathermap:generate' 2>&1)"; RC=$?
check "weathermap:generate exits 0" 0 "$RC"
[ -n "$OUT" ] && echo "        $OUT"
as_ln "cat storage/app/weathermap/output/map-${MAP_ID}.json" > "$TMP/map.json" 2>/dev/null
python3 - "$TMP/map.json" 2> "$TMP/jsonerr" <<'PY' && pass "JSON v2: version 2, warncount 0, both links + OVERLIBGRAPH hover" || fail "JSON v2 content" "$(cat "$TMP/jsonerr")"
import json, sys
j = json.load(open(sys.argv[1]))
assert j["version"] == 2, "version"
assert j["warncount"] == 0, "warncount=%s" % j["warncount"]
names = {a["item"]["name"] for a in j["areas"] if a["item"]["type"] == "link"}
assert {"core1-core2", "core2-edge1"} <= names, names
hov = [a["hover"] for a in j["areas"] if a["item"]["name"] == "core1-core2" and a["hover"]]
assert hov and hov[0]["graphs"], "overlib graph missing"
PY
SIZE="$(as_ln "stat -c %s storage/app/weathermap/output/map-${MAP_ID}.png" 2>/dev/null)"
if [ "${SIZE:-0}" -gt 1000 ]; then pass "PNG written (${SIZE} bytes)"; else fail "PNG written" "size '${SIZE:-}'"; fi
# The JSON v2 holds no per-link in/out values (its traffic section is animation regions only), so the port values
# are checked on the code path the engine uses for librenms:port:N: LibrenmsRrdReader (non-null in and out).
PORT_ID="$(sql "select port_id from ports where ifAlias='wm-e2e uplink'")"
VALS="$(as_ln "php artisan tinker --execute='echo json_encode((new LibrenmsWeathermap\\Engine\\LibrenmsRrdReader(app(LibreNMS\\RRD\\Backend\\RrdBackendInterface::class)))($PORT_ID,\"INOCTETS\",\"OUTOCTETS\"));'" 2>&1 | tail -1)"
if printf '%s' "$VALS" | python3 -c 'import json,sys; v=json.load(sys.stdin); assert v[0] and v[1] and v[0]>0 and v[1]>0, v' 2>/dev/null; then
  pass "librenms:port:$PORT_ID reader returns non-null in/out ($VALS)"
else
  fail "librenms:port:$PORT_ID reader returns non-null in/out" "$VALS"
fi

# --- HTTP ------------------------------------------------------------------------------------------------------------
LIST="$(curl -s -b "$JAR" -c "$JAR" "$BASE/plugin/weathermap")"
if printf '%s' "$LIST" | grep -q "Weathermap E2E fixture\|wm-e2e"; then pass "GET /plugin/weathermap lists the map"; else fail "GET /plugin/weathermap lists the map"; fi
check "GET /plugin/weathermap/map/$MAP_ID" 200 "$(code "$BASE/plugin/weathermap/map/$MAP_ID")"
HDR="$(curl -s -D - -o "$TMP/img.png" -b "$JAR" -c "$JAR" "$BASE/plugin/weathermap/map/$MAP_ID/image" | tr -d '\r')"
check "image HTTP status" 200 "$(printf '%s' "$HDR" | head -1 | awk '{print $2}')"
if printf '%s' "$HDR" | grep -qi '^content-type: image/png'; then pass "image Content-Type image/png"; else fail "image Content-Type image/png" "$(printf '%s' "$HDR" | grep -i content-type)"; fi
if printf '%s' "$HDR" | grep -qi '^x-content-type-options: nosniff'; then pass "image X-Content-Type-Options: nosniff"; else fail "image X-Content-Type-Options: nosniff"; fi
if [ "$(head -c 4 "$TMP/img.png" | od -An -tx1 | tr -d ' \n')" = "89504e47" ]; then pass "image body is a PNG"; else fail "image body is a PNG"; fi
check "GET thumb" 200 "$(code "$BASE/plugin/weathermap/map/$MAP_ID/thumb")"
check "GET /plugin/weathermap/manage (admin)" 200 "$(code "$BASE/plugin/weathermap/manage")"
check "editor GET (mapname=wm-e2e.conf)" 200 "$(code "$BASE/plugin/weathermap/editor?mapname=wm-e2e.conf")"
check "editor GET mutation (delete_node) -> 405" 405 "$(code "$BASE/plugin/weathermap/editor?action=delete_node&mapname=wm-e2e.conf&param=core1")"
TRAV="$(code --path-as-is "$BASE/plugin/weathermap/editor-asset/js/../../composer.json")"
case "$TRAV" in 400|403|404) pass "editor asset path traversal refused (HTTP $TRAV)";; *) fail "editor asset path traversal refused" "HTTP $TRAV";; esac
check "unauthenticated map page -> 302 to login" 302 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/plugin/weathermap/map/$MAP_ID")"

# --- route cache -----------------------------------------------------------------------------------------------------
as_ln "php artisan route:cache" >/dev/null 2>&1; check "artisan route:cache exits 0" 0 $?
check "map page still 200 with cached routes" 200 "$(code "$BASE/plugin/weathermap/map/$MAP_ID")"
check "editor GET mutation still 405 with cached routes" 405 "$(code "$BASE/plugin/weathermap/editor?action=delete_node&mapname=wm-e2e.conf")"
as_ln "php artisan route:clear" >/dev/null 2>&1; check "artisan route:clear exits 0" 0 $?

# --- disable / enable ------------------------------------------------------------------------------------------------
as_ln "./lnms plugin:disable weathermap" >/dev/null 2>&1; check "lnms plugin:disable weathermap exits 0" 0 $?
check "disabled: map page -> 404" 404 "$(code "$BASE/plugin/weathermap/map/$MAP_ID")"
check "disabled: image -> 404" 404 "$(code "$BASE/plugin/weathermap/map/$MAP_ID/image")"
check "disabled: manage -> 404" 404 "$(code "$BASE/plugin/weathermap/manage")"
check "disabled: editor -> 404" 404 "$(code "$BASE/plugin/weathermap/editor?mapname=wm-e2e.conf")"
as_ln "./lnms plugin:enable weathermap" >/dev/null 2>&1; check "lnms plugin:enable weathermap exits 0" 0 $?
as_ln "php artisan route:clear" >/dev/null 2>&1
check "re-enabled: map page 200" 200 "$(code "$BASE/plugin/weathermap/map/$MAP_ID")"
check "re-enabled: editor 200" 200 "$(code "$BASE/plugin/weathermap/editor?mapname=wm-e2e.conf")"

# --- L7 facts --------------------------------------------------------------------------------------------------------
if as_ln "php artisan route:list --name=plugin.page --json" 2>/dev/null | grep -q '"name":"plugin.page"'; then pass "L7: route plugin.page exists (GET plugin/{plugin})"; else fail "L7: route plugin.page exists"; fi
GATES="$(as_ln "php artisan tinker --execute='echo json_encode([Gate::has(\"global-read\"), Gate::has(\"admin\")]);'" 2>&1 | tail -1)"
check "L7: gates global-read + admin defined" "[true,true]" "$GATES"
JQ="$(as_ln "head -c 400 html/js/jquery.min.js | grep -o 'jQuery v[0-9.]*' | head -1" 2>/dev/null)"
echo "INFO  L7: LibreNMS serves ${JQ:-jQuery (version not found in header)}"
PI="$(as_ln "composer show librenms/plugin-interfaces 2>/dev/null | grep -E '^versions'")"
if printf '%s' "$PI" | grep -q '1\.'; then pass "L7: librenms/plugin-interfaces is 1.x ($PI)"; else fail "L7: librenms/plugin-interfaces is 1.x" "$PI"; fi

echo "== ${FAILS} failed check(s) =="
[ "$FAILS" -eq 0 ]
