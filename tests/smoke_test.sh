#!/usr/bin/env bash
# End-to-end smoke test with synthetic data in a temporary folder. Never touches config.php or data/.
# Usage: bash tests/smoke_test.sh [care-placement|rainbow-sales]
# Also runs tests/followup_unit_test.php, tests/heat_unit_test.php, tests/today_unit_test.php, tests/setup_unit_test.php, tests/attachments_unit_test.php and (when node is installed) tests/followup_presets_test.js.
# Prints the path of a timestamped TXT report, then PASS or FAIL.
set -u   # no pipefail on purpose: "curl | grep -q" gets SIGPIPE when grep exits early and would fail randomly
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PRESET="${1:-care-placement}"
TMP="$(mktemp -d)"
PORT="${SMOKE_PORT:-8765}"
BASE="http://127.0.0.1:$PORT"
TS="$(date +%Y%m%d_%H%M%S)"
REPORT="${SMOKE_REPORT_DIR:-/tmp}/SMOKE_TEST_${PRESET}_$TS.txt"
PASS=0; FAIL=0
J="$TMP/cookies"

log() { echo "$*" >> "$REPORT"; }
ok() { if [ "$1" = 0 ]; then PASS=$((PASS+1)); log "PASS  $2"; else FAIL=$((FAIL+1)); log "FAIL  $2"; fi; }

PW="smoke-test-password-$RANDOM"
MISMATCH_INPUT="$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')"
PREVIEW_INPUT="$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')"
HASH="$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PW")"
TOKEN="test_token_not_real"
cat > "$TMP/config.php" <<PHP
<?php
\$c = require '$ROOT/config.example.php';
\$c['admin_password_hash'] = '$HASH';
\$c['data_dir'] = '$TMP/data';
\$c['pipeline'] = '$PRESET';
\$c['public_base_url'] = '$BASE';
\$c['twilio_auth_token'] = '$TOKEN';
\$c['auto_refresh_seconds'] = 0;
return \$c;
PHP
export CRM_CONFIG="$TMP/config.php"

log "SMOKE TEST $TS  preset=$PRESET"
if git -C "$ROOT" rev-parse --git-dir >/dev/null 2>&1; then
  IGN="$(git -C "$ROOT" ls-files --others --ignored --exclude-standard -- src public tools tests deploy docs)"
  [ -z "$IGN" ]; ok $? "no app file is hidden by .gitignore ${IGN:+($IGN)}"
fi
for f in $(cd "$ROOT" && find . -name '*.php' ! -path './.git/*' | sort); do
  php -l "$ROOT/$f" >/dev/null 2>&1; ok $? "php -l $f"
done
php "$ROOT/tools/seed_demo.php" "$PRESET" >/dev/null; ok $? "seed demo data"
php "$ROOT/tests/followup_unit_test.php" > "$TMP/fu_unit.txt" 2>&1; ok $? "follow-ups: unit tests (dates, states, seed dates) pass"
php "$ROOT/tests/heat_unit_test.php" > "$TMP/heat_unit.txt" 2>&1; ok $? "heat: unit tests (0..100 validation, automatic heat, records without heat) pass"
php "$ROOT/tests/touch_unit_test.php" > "$TMP/touch_unit.txt" 2>&1; ok $? "touches: unit tests (kinds, heat lift, timeline text) pass"
if command -v node >/dev/null 2>&1; then node "$ROOT/tests/followup_presets_test.js" > "$TMP/fu_js.txt" 2>&1; ok $? "follow-ups: JS preset tests (Tomorrow, +3 days, Next Mon, badges) pass"; else log "SKIP  JS preset tests (node not installed)"; fi

php -S 127.0.0.1:$PORT -t "$ROOT/public" >"$TMP/server.log" 2>&1 &
SRV=$!
trap 'kill $SRV ${SRV2:-} 2>/dev/null; rm -rf "$TMP"' EXIT
for i in $(seq 1 30); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done

code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
[ "$(code "$BASE/index.php")" = 302 ]; ok $? "board redirects to login when logged out"
[ "$(code -X POST -H 'Content-Type: application/json' -d '{"action":"urgent","id":"demo_001"}' "$BASE/save.php")" = 401 ]; ok $? "save.php refuses anonymous JSON (401)"

csrf_from() { grep -o 'name="csrf" value="[0-9a-f]*"' | head -1 | sed 's/.*value="//; s/"//'; }
LOGIN_CSRF="$(curl -s -c "$J" -b "$J" "$BASE/login.php" | csrf_from)"
[ -n "$LOGIN_CSRF" ]; ok $? "login form has CSRF token"
[ "$(code -c "$J" -b "$J" --data-urlencode "csrf=$LOGIN_CSRF" --data-urlencode user=admin --data-urlencode password=wrong "$BASE/login.php")" = 200 ]; ok $? "wrong password stays on login"
[ "$(code -c "$J" -b "$J" --data-urlencode "csrf=bad" --data-urlencode user=admin --data-urlencode "password=$PW" "$BASE/login.php")" = 403 ]; ok $? "login without valid CSRF is rejected (403)"
LOGIN_CSRF="$(curl -s -c "$J" -b "$J" "$BASE/login.php" | csrf_from)"
[ "$(code -c "$J" -b "$J" --data-urlencode "csrf=$LOGIN_CSRF" --data-urlencode user=admin --data-urlencode "password=$PW" "$BASE/login.php")" = 302 ]; ok $? "correct login redirects to board"

BOARD="$(curl -s -c "$J" -b "$J" "$BASE/index.php")"

# ---- Today list ----
php "$ROOT/tests/today_unit_test.php" > "$TMP/today_unit.txt" 2>&1; ok $? "today: unit tests (order, one row per lead, chips, Done left out, tel digits) pass"
echo "$BOARD" | grep -q 'id="todayBtn"'; ok $? "today: Today button is in the top bar"
echo "$BOARD" | grep -q 'id="todayPanel"'; ok $? "today: Today panel markup is on the board page"
echo "$BOARD" | grep -q 'assets/today.js'; ok $? "today: today.js is loaded"
echo "$BOARD" | grep -q 'id="todayEmpty"[^>]*>Nothing due today'; ok $? "today: empty state text is present"
LIB="$(curl -s -b "$J" "$BASE/index.php?view=library")"
echo "$LIB" | grep -q 'id="todayBtn"' && echo "$LIB" | grep -q 'id="todayPanel"' && echo "$LIB" | grep -q 'assets/today.js' && echo "$LIB" | grep -q 'assets/library.js'; ok $? "today: Library view includes the Today button, panel and both scripts"
[ "$(code "$BASE/today.php")" = 401 ]; ok $? "today: today.php refuses logged-out visitors (401)"
[ "$(code -b "$J" -X POST "$BASE/today.php")" = 405 ]; ok $? "today: today.php is GET only (POST gets 405)"
TJ="$(curl -s -b "$J" "$BASE/today.php")"
echo "$TJ" | grep -q '"ok":true'; ok $? "today: today.php returns JSON for a logged-in user"
TJ_EXPECT="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; $r=today_list(leads_all(), array_keys(pipeline()["stages"]), date("Y-m-d")); echo implode(",", array_map(fn($x)=>$x["id"].":".$x["reason"], $r));')"
TJ_GOT="$(echo "$TJ" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo implode(",", array_map(fn($x)=>$x["id"].":".$x["reason"], $d["items"] ?? []));')"
[ -n "$TJ_EXPECT" ] && [ "$TJ_GOT" = "$TJ_EXPECT" ]; ok $? "today: list order matches the rule ($TJ_GOT)"
TJ_N="$(echo "$TJ" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo (int)($d["count"] ?? -1);')"
[ "$TJ_N" -gt 0 ]; ok $? "today: seeded demo has a non-empty Today list ($TJ_N)"
echo "$TJ" | grep -o '"tel":"[^"]*"' | grep -vE '^"tel":"[0-9+]*"$'; [ $? -ne 0 ]; ok $? "today: tel values contain only digits and +"
if [ "$PRESET" = care-placement ]; then
  [ "$TJ_GOT" = "demo_001:overdue,demo_003:overdue,demo_002:due,demo_007:urgent,demo_009:urgent,demo_012:urgent" ]; ok $? "today: care-placement demo lists Rivera, Okafor (overdue), Chen (due today), Nguyen, Brooks, Kowalski (urgent)"
fi


# ---- Board is one colored column per stage ----
NSTAGES="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo count(pipeline()["stages"]);')"
[ "$(echo "$BOARD" | grep -o '<section class="column"' | wc -l)" = "$NSTAGES" ]; ok $? "board has one column per stage ($NSTAGES)"
[ "$(echo "$BOARD" | grep -o 'class="column" data-stage="[a-z0-9_]*" style="--stage:#[0-9a-fA-F]*' | sed 's/.*--stage://' | sort -u | wc -l)" = "$NSTAGES" ]; ok $? "every column has its own color"
echo "$BOARD" | grep -q 'class="tabs"'; [ $? -ne 0 ]; ok $? "no stage filter tabs on the board"
echo "$BOARD" | grep -q 'class="count"'; ok $? "each column header shows a count"
echo "$BOARD" | grep -q 'id="columns"'; ok $? "board scroller present (sideways scroll with sticky headers)"
[ "$(echo "$BOARD" | grep -o '<button type="button" class="pill" data-toggle="[a-z0-9_]*"' | wc -l)" = "$NSTAGES" ]; ok $? "top pill bar: one toggle button per stage"
echo "$BOARD" | grep -q 'class="pill pillAll" data-toggle="all"'; ok $? "top pill bar: All button"
[ "$(echo "$BOARD" | grep -o 'aria-pressed="true"' | wc -l)" = "$((NSTAGES+1))" ]; ok $? "top pill bar: buttons are toggles (aria-pressed) and start on"
[ "$(echo "$BOARD" | grep -o '<span class="dot"' | wc -l)" = "$NSTAGES" ]; ok $? "top pill bar: colored dot on each stage pill"
for st in $(php -r 'require "'"$ROOT"'/src/bootstrap.php"; foreach(pipeline()["stages"] as $s) echo $s["id"]," ";'); do
  PC="$(echo "$BOARD" | grep -o "data-toggle=\"$st\" aria-pressed=\"true\"[^<]*<span class=\"dot\"[^>]*></span>[^<]*<span class=\"n\">[0-9]*" | grep -o '[0-9]*$')"
  CC="$(echo "$BOARD" | awk -v st="data-stage=\"$st\"" 'index($0,st){f=1} f&&/<\/section>/{exit} f' | grep -o '<span class="count">[0-9]*' | grep -o '[0-9]*$')"
  [ -n "$PC" ] && [ "$PC" = "$CC" ]; ok $? "pill count for $st equals column count ($PC)"
done
grep -q 'cbcrmHiddenColumns' "$ROOT/public/assets/app.js" && grep -q 'localStorage' "$ROOT/public/assets/app.js"; ok $? "column visibility is remembered in localStorage"
grep -q "pointerdown" "$ROOT/public/assets/app.js" && grep -q "setPointerCapture" "$ROOT/public/assets/app.js" && ! grep -q "draggable=\"true\"" "$ROOT/public/index.php"; ok $? "drag and drop uses Pointer Events (touch, pen, mouse), not HTML5 drag"
echo "$BOARD" | grep -q 'data-stage="[a-z0-9_]*" data-id='; ok $? "cards know their stage (for drag targets)"
grep -q 'scroll-snap-type' "$ROOT/public/assets/app.css" && grep -q 'position:sticky;top:0' "$ROOT/public/assets/app.css"; ok $? "CSS has scroll snap and sticky column headers"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; $bad=[]; $all=array_merge(["x"=>["stages"=>pipeline()["stages"]]], []); $c=require "'"$ROOT"'/config.example.php"; foreach($c["presets"] as $n=>$p){ foreach($p["stages"] as $st){ $bg=$st["color"]; $on=on_color($bg); $l1=color_luminance($bg); $l2=color_luminance($on); $r=(max($l1,$l2)+.05)/(min($l1,$l2)+.05); if($r<4.5) $bad[]="$n/$st[id] ".round($r,2); } $cols=array_map(fn($s)=>strtolower($s["color"]),$p["stages"]); if(count(array_unique($cols))!==count($cols)) $bad[]="$n duplicate colors"; } exit($bad?1:0);'; ok $? "preset header text has contrast of at least 4.5:1 and no duplicate colors"
FIRST="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo leads_all()[0]["name"];')"
echo "$BOARD" | grep -q "$FIRST"; ok $? "board shows demo record ($FIRST)"
CSRF="$(echo "$BOARD" | grep -o 'name="csrf-token" content="[0-9a-f]*"' | sed 's/.*content="//; s/"//')"
[ -n "$CSRF" ]; ok $? "board page carries CSRF meta token"

LEAD="$(curl -s -b "$J" "$BASE/lead.php?id=demo_001")"
echo "$LEAD" | grep -q "Timeline"; ok $? "lead detail page renders"
[ "$(code -b "$J" "$BASE/lead.php?id=nope")" = 404 ]; ok $? "unknown lead gives 404"

post_json() { curl -s -b "$J" -H 'Content-Type: application/json' -H "X-CSRF-Token: $1" -d "$2" "$BASE/save.php"; }
post_json "$CSRF" '{"action":"note","id":"demo_002","note":"Smoke test next step"}' | grep -q '"ok":true'; ok $? "card note saves (JSON + CSRF header)"
[ "$(code -b "$J" -H 'Content-Type: application/json' -d '{"action":"note","id":"demo_002","note":"x"}' "$BASE/save.php")" = 403 ]; ok $? "JSON save without CSRF is rejected (403)"
[ "$(code -b "$J" --data-urlencode "csrf=$CSRF" --data-urlencode action=add_note --data-urlencode id=demo_002 --data-urlencode "body=Timeline smoke note" "$BASE/save.php")" = 303 ]; ok $? "timeline note form posts"
curl -s -b "$J" "$BASE/lead.php?id=demo_002" | grep -q "Timeline smoke note"; ok $? "timeline note appears on lead page"

LAST_STAGE="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo array_key_last(pipeline()["stages"]);')"
post_json "$CSRF" "{\"action\":\"status\",\"id\":\"demo_002\",\"status\":\"$LAST_STAGE\"}" | grep -q '"ok":true'; ok $? "stage change to $LAST_STAGE"
curl -s -b "$J" "$BASE/index.php" | awk -v st="data-stage=\"$LAST_STAGE\"" 'index($0,st){f=1} f&&/<\/section>/{exit} f' | grep -q 'id="lead-demo_002"'; ok $? "moved card now sits in the $LAST_STAGE column"
post_json "$CSRF" '{"action":"status","id":"demo_002","status":"not_a_stage"}' | grep -q '"ok":false'; ok $? "invalid stage is refused"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l=lead_find("demo_002"); exit(($l["status"]==="'"$LAST_STAGE"'" && $l["note"]==="Smoke test next step") ? 0 : 1);'; ok $? "data file shows new stage and note"
post_json "$CSRF" '{"action":"urgent","id":"demo_003"}' | grep -q '"ok":true'; ok $? "urgent toggle"

# ---- Follow-up dates and the Due focus filter ----
fu_code() { curl -s -o /dev/null -w '%{http_code}' -b "$J" -H 'Content-Type: application/json' -H "X-CSRF-Token: $CSRF" -d "$1" "$BASE/save.php"; }
fu_data() { php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l=lead_find($argv[1]); echo $l["followup_at"] ?? "(none)";' "$1"; }
fu_rel() { php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo date($argv[2], strtotime($argv[1]));' -- "$1" "${2:-Y-m-d}"; }
due_n() { curl -s -b "$J" "$BASE/index.php" | grep -o 'class="pill pillDue[^>]*>Due <span class="n">[0-9]*' | grep -o '[0-9]*$'; }
TODAY_FU="$(fu_rel today)"
FB="$(curl -s -b "$J" "$BASE/index.php")"
[ "$(echo "$FB" | grep -o 'class="fuBadge fu-overdue"' | wc -l)" = 2 ]; ok $? "follow-ups: seeded board shows 2 red Overdue badges"
[ "$(echo "$FB" | grep -o 'class="fuBadge fu-today"' | wc -l)" = 1 ]; ok $? "follow-ups: seeded board shows 1 amber Due today badge"
UPCOMING=2; [ "$PRESET" = care-placement ] && UPCOMING=6 # care-placement demo set has 17 records, 6 with upcoming follow-ups
[ "$(echo "$FB" | grep -o 'class="fuBadge fu-upcoming"' | wc -l)" = "$UPCOMING" ]; ok $? "follow-ups: seeded board shows $UPCOMING muted upcoming badges"
echo "$FB" | grep -q 'class="fuBadge fu-none"'; ok $? "follow-ups: records without a date show a quiet '+ Follow-up' button (backward compatible)"
echo "$FB" | grep -q "Overdue · $(fu_rel '-2 days' 'M j')"; ok $? "follow-ups: Overdue badge text names the date"
echo "$FB" | grep -q '>Due today</button>'; ok $? "follow-ups: Due today badge text"
echo "$FB" | grep -q '<button type="button" class="pill pillDue hasOverdue" data-toggle="due" aria-pressed="false"'; ok $? "follow-ups: top-bar Due pill is a button with aria-pressed, highlighted while something is overdue"
[ "$(due_n)" = 3 ]; ok $? "follow-ups: Due pill counts overdue + due today (3)"
echo "$FB" | grep -q "window.CRM_TODAY = \"$TODAY_FU\""; ok $? "follow-ups: page hands the server's date to the browser ($TODAY_FU)"
SEED1="$(fu_data demo_001)"
echo "$FB" | grep -q "data-id=\"demo_001\" data-name=\"[^\"]*\" data-note=\"[^\"]*\" data-followup=\"$SEED1\""; ok $? "follow-ups: card carries its date (demo_001 = $SEED1)"
[ "$(echo "$FB" | grep -o 'data-preset="[a-z0-9]*"' | sort -u | tr '\n' ' ')" = 'data-preset="clear" data-preset="nextmon" data-preset="plus3" data-preset="tomorrow" ' ]; ok $? "follow-ups: bottom sheet has Tomorrow, +3 days, Next Mon and Clear"
echo "$FB" | grep -q 'id="fuDate"' && echo "$FB" | grep -q 'type="date"'; ok $? "follow-ups: bottom sheet has a native date input"
[ "$(echo "$FB" | grep -o 'class="colEmpty colEmptyDue"' | wc -l)" = "$NSTAGES" ]; ok $? "follow-ups: every column has a 'No follow-ups due' message for the Due filter"
echo "$FB" | grep -n 'assets/followup.js\|assets/app.js' | head -2 | tr -d '\n' | grep -q 'followup.js.*app.js'; ok $? "follow-ups: followup.js loads before app.js"
grep -q 'cbcrmDueOnly' "$ROOT/public/assets/app.js" && grep -q "fuHidden" "$ROOT/public/assets/app.js" && grep -q "fuHidden" "$ROOT/public/assets/app.css"; ok $? "follow-ups: Due filter is remembered (localStorage) and hides non-due cards"
curl -s -b "$J" "$BASE/lead.php?id=demo_001" | grep -q 'name="followup_at" type="date"'; ok $? "follow-ups: lead page has a follow-up date field"
# API: valid, invalid, clear
LEAD_FU="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; foreach (leads_all() as $l) { if (!isset($l["followup_at"]) && !in_array($l["id"], ["demo_001","demo_002","demo_003"], true)) { echo $l["id"]; break; } }')"
[ -n "$LEAD_FU" ]; ok $? "follow-ups: found a seeded record without a date to test with ($LEAD_FU)"
[ "$(fu_data $LEAD_FU)" = "(none)" ]; ok $? "follow-ups: a seeded record without followup_at has no such key (no migration)"
R1="$(post_json "$CSRF" "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":\"$(fu_rel '+3 days')\"}")"
echo "$R1" | grep -q '"ok":true' && echo "$R1" | grep -q "\"followup_at\":\"$(fu_rel '+3 days')\""; ok $? "follow-ups: valid date saves and is echoed back"
[ "$(fu_data $LEAD_FU)" = "$(fu_rel '+3 days')" ]; ok $? "follow-ups: data file holds the date"
[ "$(fu_code "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":\"2026-02-30\"}")" = 400 ]; ok $? "follow-ups: 2026-02-30 is refused (400)"
[ "$(fu_data $LEAD_FU)" = "$(fu_rel '+3 days')" ]; ok $? "follow-ups: refused date changed nothing"
for bad in '"2026-13-01"' '"2027-02-29"' '"12/09/2026"' '"tomorrow"' '"2026-1-5"' '20261209' '["2026-12-09"]' 'true'; do
  [ "$(fu_code "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":$bad}")" = 400 ]; ok $? "follow-ups: $bad is refused (400)"
done
[ "$(fu_code "{\"action\":\"followup\",\"id\":\"$LEAD_FU\"}")" = 400 ]; ok $? "follow-ups: request without followup_at is refused (400), never clears by accident"
[ "$(fu_code '{"action":"followup","id":"nope","followup_at":"2026-12-09"}')" = 400 ]; ok $? "follow-ups: unknown record is refused (400)"
[ "$(code -b "$J" -H 'Content-Type: application/json' -d "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":\"2030-01-01\"}" "$BASE/save.php")" = 403 ]; ok $? "follow-ups: save without CSRF token is refused (403)"
[ "$(fu_data $LEAD_FU)" = "$(fu_rel '+3 days')" ]; ok $? "follow-ups: refused saves changed nothing"
post_json "$CSRF" "{\"action\":\"note\",\"id\":\"$LEAD_FU\",\"note\":\"Keeps its date\"}" >/dev/null
[ "$(fu_data $LEAD_FU)" = "$(fu_rel '+3 days')" ]; ok $? "follow-ups: editing the note keeps the date"
post_json "$CSRF" "{\"action\":\"status\",\"id\":\"$LEAD_FU\",\"status\":\"$LAST_STAGE\"}" >/dev/null
[ "$(fu_data $LEAD_FU)" = "$(fu_rel '+3 days')" ]; ok $? "follow-ups: moving the card keeps the date"
# Due count and badges update with the data
post_json "$CSRF" "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":\"$TODAY_FU\"}" >/dev/null
[ "$(due_n)" = 4 ]; ok $? "follow-ups: setting today raises the Due count to 4"
post_json "$CSRF" "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":\"$(fu_rel yesterday)\"}" >/dev/null
curl -s -b "$J" "$BASE/index.php" | grep -q "Overdue · $(fu_rel yesterday 'M j')"; ok $? "follow-ups: yesterday shows 'Overdue · $(fu_rel yesterday 'M j')'"
post_json "$CSRF" "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":\"$(fu_rel tomorrow)\"}" >/dev/null
[ "$(due_n)" = 3 ]; ok $? "follow-ups: moving it to tomorrow drops the Due count back to 3"
post_json "$CSRF" "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":null}" | grep -q '"ok":true'; ok $? "follow-ups: null clears"
[ "$(fu_data $LEAD_FU)" = "(none)" ]; ok $? "follow-ups: cleared record has no followup_at key again"
post_json "$CSRF" "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":\"$(fu_rel '+5 days')\"}" >/dev/null
post_json "$CSRF" "{\"action\":\"followup\",\"id\":\"$LEAD_FU\",\"followup_at\":\"\"}" | grep -q '"ok":true'; ok $? "follow-ups: empty string clears"
[ "$(fu_data $LEAD_FU)" = "(none)" ]; ok $? "follow-ups: empty string removed the date"
# The lead page form
[ "$(code -b "$J" --data-urlencode "csrf=$CSRF" --data-urlencode action=update --data-urlencode id=$LEAD_FU --data-urlencode "name=Form Renamed" --data-urlencode followup_at=2026-02-30 "$BASE/save.php")" = 400 ]; ok $? "follow-ups: lead form with 2026-02-30 is refused (400)"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; exit(lead_find("'$LEAD_FU'")["name"] !== "Form Renamed" ? 0 : 1);'; ok $? "follow-ups: refused form saved nothing else either"
[ "$(code -b "$J" --data-urlencode "csrf=$CSRF" --data-urlencode action=update --data-urlencode id=$LEAD_FU --data-urlencode "name=Form Renamed" --data-urlencode "followup_at=$(fu_rel '+4 days')" "$BASE/save.php")" = 303 ]; ok $? "follow-ups: lead form with a real date saves"
[ "$(fu_data $LEAD_FU)" = "$(fu_rel '+4 days')" ]; ok $? "follow-ups: form saved the date"
curl -s -b "$J" "$BASE/lead.php?id=$LEAD_FU" | grep -q "name=\"followup_at\" type=\"date\" value=\"$(fu_rel '+4 days')\""; ok $? "follow-ups: lead page shows the saved date"
[ "$(code -b "$J" --data-urlencode "csrf=$CSRF" --data-urlencode action=update --data-urlencode id=$LEAD_FU --data-urlencode "followup_at=" "$BASE/save.php")" = 303 ]; ok $? "follow-ups: empty date field in the form clears it"
[ "$(fu_data $LEAD_FU)" = "(none)" ]; ok $? "follow-ups: form cleared the date"
# A value someone typed into the data file by hand must never break the board
php -r 'require "'"$ROOT"'/src/bootstrap.php"; lead_update("'$LEAD_FU'", function(array &$l){ $l["followup_at"]="garbage"; });'
[ "$(code -b "$J" "$BASE/index.php")" = 200 ] && [ "$(code -b "$J" "$BASE/lead.php?id=$LEAD_FU")" = 200 ]; ok $? "follow-ups: a bad value in the data file is ignored, board and lead page still load"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; lead_update("'$LEAD_FU'", function(array &$l){ unset($l["followup_at"]); });'

# ---- Heat (0-100) for the Tilty views, and the Board | Tilty | Tilty 3D switcher ----
HB="$(curl -s -b "$J" "$BASE/index.php")"
echo "$HB" | grep -q 'id="viewSeg" role="tablist"'; ok $? "views: Board | Tilty | Tilty 3D switcher in the header"
for v in board tilty tilty3d; do echo "$HB" | grep -q "class=\"viewBtn\" data-view=\"$v\""; ok $? "views: switcher has $v"; done
echo "$HB" | grep -q 'data-view="board" aria-selected="true"' && echo "$HB" | grep -q 'data-view="tilty" aria-selected="false"'; ok $? "views: Board is selected by default (existing users see the classic board)"
echo "$HB" | grep -q "localStorage.setItem('tilty3d.view'"; ok $? "views: a ?view= choice is saved to localStorage (tilty3d.view) before the page paints"
echo "$HB" | grep -q 'href="assets/views.css"' && echo "$HB" | grep -q 'src="assets/views.js"'; ok $? "views: views.css and views.js are loaded"
echo "$HB" | grep -n 'assets/app.js\|assets/views.js' | head -2 | tr -d '\n' | grep -q 'app.js.*views.js'; ok $? "views: views.js loads after app.js"
echo "$HB" | grep -q 'id="tvWrap"' && echo "$HB" | grep -q 'id="tBoard"' && echo "$HB" | grep -q '<canvas id="t3cv"' && echo "$HB" | grep -q 'id="insp"' && echo "$HB" | grep -q 'id="tweak" hidden'; ok $? "views: Tilty board, Tilty 3D canvas, inspector and (closed) Tweak drawer are in the page"
echo "$HB" | CRM_ROOT="$ROOT" php -r 'require getenv("CRM_ROOT")."/src/bootstrap.php"; $h=stream_get_contents(STDIN); if(!preg_match("#<script type=\"application/json\" id=\"crmData\">(.*?)<\/script>#s",$h,$m)) exit(1); $d=json_decode($m[1],true); if(!is_array($d)) exit(2); $p=pipeline()["stages"]; if(array_column($d["stages"],"id")!==array_keys($p) || array_column($d["stages"],"color")!==array_column(array_values($p),"color")) exit(3); if(count($d["leads"])!==count(leads_all())) exit(4); foreach($d["leads"] as $l){ if(!is_int($l["heat"]) || $l["heat"]<0 || $l["heat"]>100 || !isset($p[$l["stage"]])) exit(5);} exit(0);'; ok $? "views: page data has every config stage (ids + colors, $NSTAGES) and every record with a heat 0-100"
! grep -qE "'(new|contacted|consult|placed|done|waiting|proposal|closed|won)'" "$ROOT/public/assets/views.js"; ok $? "views: no stage ids hardcoded in views.js (stages come from config.php)"
! grep -qiE "getContext\(['\"](webgl|experimental-webgl)" "$ROOT/public/assets/views.js" && grep -q "getContext('2d')" "$ROOT/public/assets/views.js" && [ -z "$(grep -ohE 'https?://[^"'"'"' )]+' "$ROOT/public/assets/views.js" "$ROOT/public/assets/views.css" | grep -v '^http://www.w3.org/2000/svg$')" ]; ok $? "views: plain 2D canvas (no WebGL) and no external URLs (zero dependencies)"
grep -q 'Edge-On Heat' "$ROOT/public/assets/views.js" && grep -q "theme: 'light'" "$ROOT/public/assets/views.js" && grep -q 'pitch: 14, roll: -6' "$ROOT/public/assets/views.js"; ok $? "views: Tilty 3D defaults to Clean Light + Edge-On Heat (14 / -6 / -24)"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; $ids=array_keys(pipeline()["stages"]); $n=count($ids); $fast=false; $drift=false; foreach (leads_all() as $l) { if (!heat_is_set($l)) exit(1); $i=array_search($l["status"],$ids,true); $d=$l["heat"]-heat_baseline((int)$i,$n); if ($i===0 && $d>=18) $fast=true; if ($i>0 && $i<$n-1 && $d<=-18) $drift=true; } exit($fast && $drift ? 0 : 2);'; ok $? "heat: demo seed has a heat on every record, a hot first-stage Fast Track lead and a cooled late-stage Drift Zone lead"
heat_data() { php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l=lead_find($argv[1]); echo array_key_exists("heat",$l) ? json_encode($l["heat"]) : "(none)";' "$1"; }
stage_data() { php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo lead_find($argv[1])["status"] ?? "";' "$1"; }
HR="$(post_json "$CSRF" '{"action":"create","name":"Heat Test Record"}')"
HID="$(echo "$HR" | grep -o '"id":"[a-z0-9_]*"' | sed 's/"id":"//; s/"//')"
[ -n "$HID" ] && [ "$(heat_data "$HID")" = "(none)" ]; ok $? "heat: a new record has no heat key (automatic heat, no migration)"
curl -s -b "$J" "$BASE/index.php" | grep -q "\"id\":\"$HID\"[^}]*\"heat\":18,\"heatSet\":false"; ok $? "heat: record without heat shows automatic heat 18 (first stage) on the page"
for v in 0 50 100; do
  R="$(post_json "$CSRF" "{\"action\":\"heat\",\"id\":\"$HID\",\"heat\":$v}")"
  echo "$R" | grep -q '"ok":true' && echo "$R" | grep -q "\"heat\":$v,\"heat_set\":true" && [ "$(heat_data "$HID")" = "$v" ]; ok $? "heat: $v saves, is echoed back and is in the data file"
done
post_json "$CSRF" "{\"action\":\"heat\",\"id\":\"$HID\",\"heat\":\"42\"}" | grep -q '"ok":true' && [ "$(heat_data "$HID")" = 42 ]; ok $? "heat: digit string \"42\" (from a form) saves as the number 42"
for bad in -1 -5 101 105 '"hot"' '"abc"' 50.5 true '[50]' '"50abc"' '"-1"' '" 50"'; do
  [ "$(fu_code "{\"action\":\"heat\",\"id\":\"$HID\",\"heat\":$bad}")" = 400 ]; ok $? "heat: $bad is refused (400)"
done
[ "$(heat_data "$HID")" = 42 ]; ok $? "heat: refused values changed nothing"
[ "$(fu_code "{\"action\":\"heat\",\"id\":\"$HID\"}")" = 400 ]; ok $? "heat: request without heat is refused (400), never resets by accident"
[ "$(fu_code '{"action":"heat","id":"nope","heat":50}')" = 400 ]; ok $? "heat: unknown record is refused (400)"
[ "$(code -b "$J" -H 'Content-Type: application/json' -d "{\"action\":\"heat\",\"id\":\"$HID\",\"heat\":90}" "$BASE/save.php")" = 403 ]; ok $? "heat: save without CSRF token is refused (403)"
[ "$(heat_data "$HID")" = 42 ]; ok $? "heat: refused CSRF save changed nothing"
R="$(post_json "$CSRF" "{\"action\":\"heat\",\"id\":\"$HID\",\"status\":\"$LAST_STAGE\",\"heat\":77}")"
echo "$R" | grep -q "\"heat\":77,\"heat_set\":true,\"status\":\"$LAST_STAGE\"" && [ "$(heat_data "$HID")" = 77 ] && [ "$(stage_data "$HID")" = "$LAST_STAGE" ]; ok $? "heat: stage + heat move together in one save (Tilty drag and drop)"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; $t=array_column(lead_find($argv[1])["timeline"] ?? [], "type"); exit(in_array("Stage",$t,true) ? 0 : 1);' "$HID"; ok $? "heat: the stage move is logged on the timeline"
[ "$(fu_code "{\"action\":\"heat\",\"id\":\"$HID\",\"status\":\"not_a_stage\",\"heat\":10}")" = 400 ] && [ "$(heat_data "$HID")" = 77 ] && [ "$(stage_data "$HID")" = "$LAST_STAGE" ]; ok $? "heat: unknown stage is refused (400) and nothing changes"
post_json "$CSRF" "{\"action\":\"status\",\"id\":\"$HID\",\"status\":\"$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo pipeline()["default"];')\"}" >/dev/null
[ "$(heat_data "$HID")" = 77 ]; ok $? "heat: a normal stage change keeps the saved heat"
R="$(post_json "$CSRF" "{\"action\":\"heat\",\"id\":\"$HID\",\"heat\":null}")"
echo "$R" | grep -q '"heat_set":false' && [ "$(heat_data "$HID")" = "(none)" ]; ok $? "heat: null goes back to automatic heat (key removed)"
post_json "$CSRF" "{\"action\":\"heat\",\"id\":\"$HID\",\"heat\":60}" >/dev/null
post_json "$CSRF" "{\"action\":\"heat\",\"id\":\"$HID\",\"heat\":\"\"}" | grep -q '"ok":true' && [ "$(heat_data "$HID")" = "(none)" ]; ok $? "heat: empty string goes back to automatic heat"
[ "$(code -b "$J" --data-urlencode "csrf=$CSRF" --data-urlencode action=update --data-urlencode id=$HID --data-urlencode "name=Heat Form" --data-urlencode heat=33 "$BASE/save.php")" = 303 ] && [ "$(heat_data "$HID")" = 33 ]; ok $? "heat: lead page form saves heat 33"
curl -s -b "$J" "$BASE/lead.php?id=$HID" | grep -q 'name="heat" type="number" min="0" max="100" step="1" inputmode="numeric" value="33"'; ok $? "heat: lead page shows the saved heat"
[ "$(code -b "$J" --data-urlencode "csrf=$CSRF" --data-urlencode action=update --data-urlencode id=$HID --data-urlencode "name=Should Not Save" --data-urlencode heat=150 "$BASE/save.php")" = 400 ]; ok $? "heat: lead form with heat 150 is refused (400)"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; exit(lead_find($argv[1])["name"] === "Heat Form" ? 0 : 1);' "$HID" && [ "$(heat_data "$HID")" = 33 ]; ok $? "heat: refused form saved nothing else either"
[ "$(code -b "$J" --data-urlencode "csrf=$CSRF" --data-urlencode action=update --data-urlencode id=$HID --data-urlencode "heat=" "$BASE/save.php")" = 303 ] && [ "$(heat_data "$HID")" = "(none)" ]; ok $? "heat: empty heat field in the form means automatic heat"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; lead_update($argv[1], function(array &$l){ $l["heat"]="garbage"; });' "$HID"
[ "$(code -b "$J" "$BASE/index.php")" = 200 ] && curl -s -b "$J" "$BASE/index.php" | grep -q "\"id\":\"$HID\"[^}]*\"heat\":18,\"heatSet\":false"; ok $? "heat: a bad value in the data file is ignored (automatic heat), board still loads"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; lead_update($argv[1], function(array &$l){ unset($l["heat"]); });' "$HID"

# Twilio webhook: unsigned rejected, signed accepted, known number lands on the timeline.
[ "$(code -b "$J" --data-urlencode "csrf=$CSRF" --data-urlencode action=add_contact --data-urlencode id=demo_002 --data-urlencode contact_name=Test --data-urlencode contact_role=Helper --data-urlencode "contact_phone=(213) 555-0177" "$BASE/save.php")" = 303 ]; ok $? "add contact"
[ "$(code -d 'From=%2B12135550177&Body=hi' "$BASE/webhooks/twilio_sms.php")" = 403 ]; ok $? "unsigned Twilio webhook rejected (403)"
SIG="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo twilio_signature_for("'"$BASE"'/webhooks/twilio_sms.php", ["From"=>"+12135550177","Body"=>"Signed smoke text","MessageSid"=>"SMtest"], "'"$TOKEN"'");')"
curl -s -H "X-Twilio-Signature: $SIG" --data-urlencode 'From=+12135550177' --data-urlencode 'Body=Signed smoke text' --data-urlencode 'MessageSid=SMtest' "$BASE/webhooks/twilio_sms.php" | grep -q '<Response>'; ok $? "signed Twilio SMS accepted"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l=lead_find("demo_002"); $b=array_column($l["timeline"] ?? [],"body"); exit(in_array("Signed smoke text",$b,true) && !empty($l["urgent"]) ? 0 : 1);'; ok $? "text from known number attached to that record and flagged urgent"
SIG2="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo twilio_signature_for("'"$BASE"'/webhooks/twilio_voice.php", ["From"=>"+12135550166"], "'"$TOKEN"'");')"
curl -s -H "X-Twilio-Signature: $SIG2" --data-urlencode 'From=+12135550166' "$BASE/webhooks/twilio_voice.php" | grep -q '<Record'; ok $? "signed voice webhook returns TwiML with Record"
SIG3="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo twilio_signature_for("'"$BASE"'/webhooks/twilio_sms.php", ["From"=>"+12135550155","Body"=>"Unknown smoke text"], "'"$TOKEN"'");')"
curl -s -o /dev/null -H "X-Twilio-Signature: $SIG3" --data-urlencode 'From=+12135550155' --data-urlencode 'Body=Unknown smoke text' "$BASE/webhooks/twilio_sms.php"
INBOX="$(curl -s -b "$J" "$BASE/inbox.php")"
echo "$INBOX" | grep -q 'Unknown smoke text' && echo "$INBOX" | grep -q 'Attach'; ok $? "text from unknown number shows in inbox with Attach"
ITEM="$(echo "$INBOX" | grep -o 'name="item_id" value="item_[0-9a-z_]*"' | head -1 | sed 's/.*value="//; s/"//')"
[ "$(code -b "$J" --data-urlencode "csrf=$CSRF" --data-urlencode action=create_from_item --data-urlencode "item_id=$ITEM" --data-urlencode "name=Inbox Smoke Person" "$BASE/save.php")" = 303 ]; ok $? "create record from inbox item"
curl -s -b "$J" "$BASE/index.php" | grep -q 'Inbox Smoke Person'; ok $? "new record from inbox is on the board"

# ---- Demo mode OFF (the default): nothing demo-related is reachable ----
curl -s "$BASE/login.php" | grep -q 'Try the demo'; [ $? -ne 0 ]; ok $? "demo off: login page has no demo button"
curl -s "$BASE/login.php" | grep -q 'demoBanner'; [ $? -ne 0 ]; ok $? "demo off: no demo banner"
DJ="$TMP/dj"; DC="$(curl -s -c "$DJ" -b "$DJ" "$BASE/login.php" | csrf_from)"
[ "$(code -c "$DJ" -b "$DJ" --data-urlencode "csrf=$DC" --data-urlencode action=demo "$BASE/login.php")" = 200 ]; ok $? "demo off: demo sign-in request is refused"
[ "$(code -b "$DJ" "$BASE/index.php")" = 302 ]; ok $? "demo off: still not signed in after demo request"
[ "$(code -b "$J" "$BASE/admin.php")" = 200 ]; ok $? "admin can open the status page"
curl -s -b "$J" "$BASE/index.php" | grep -q 'href="admin.php"'; ok $? "admin sees the Status link"
printf 'x' > "$TMP/up.txt"
[ "$(code -b "$J" -F "csrf=$CSRF" -F action=urgent -F id=demo_003 -F "file=@$TMP/up.txt" "$BASE/save.php")" = 400 ]; ok $? "file upload is refused (400)"
UPL="$(cd "$ROOT" && grep -rIlE 'move_uploaded_file|type="file"' --include='*.php' --include='*.js' public src tools 2>/dev/null | grep -vxE 'public/attachment.php|src/attachments.php|src/attachments_view.php')"; [ -z "$UPL" ]; ok $? "upload code only in the attachments files ${UPL:+($UPL)}"
CRM_CONFIG="$TMP/config.php" php "$ROOT/tools/reset_demo.php" >/dev/null 2>&1; [ $? -ne 0 ]; ok $? "demo off: reset_demo.php refuses to run"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; exit(lead_find("demo_002") ? 0 : 1);'; ok $? "demo off: data untouched by refused reset"

# ---- Log a touch ----
curl -s -b "$J" "$BASE/index.php" | grep -q 'data-action="touch"'; ok $? "touches: board cards have a Touch button"
curl -s -b "$J" "$BASE/index.php" | grep -q 'id="touchSheet"'; ok $? "touches: board has the touch sheet"
TOUCHLEAD="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; foreach (leads_all() as $l) { foreach ($l["timeline"] ?? [] as $e) { if (($e["type"] ?? "") === "Touch") { echo $l["id"]; break 2; } } }')"
[ -n "$TOUCHLEAD" ] && curl -s -b "$J" "$BASE/lead.php?id=$TOUCHLEAD" | grep -q 'type-touch'; ok $? "touches: seeded touch shows on the lead timeline (${TOUCHLEAD:-none})"
tjson() { curl -s -b "$J" -H 'Content-Type: application/json' -H 'Accept: application/json' -H "X-CSRF-Token: $CSRF" -d "$1" "$BASE/save.php"; }
CSRF="$(curl -s -b "$J" "$BASE/index.php" | grep -o 'name="csrf-token" content="[0-9a-f]*"' | sed 's/.*content="//; s/"//')"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; lead_update("demo_001", function (&$l) { $l["urgent"] = true; });'
BEFORE="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l=lead_find("demo_001"); echo heat_of($l, array_keys(pipeline()["stages"]), date("Y-m-d"));')"
R="$(tjson '{"action":"touch","id":"demo_001","kind":"called","touch_note":"Smoke touch note"}')"
echo "$R" | grep -q '"ok":true'; ok $? "touches: valid touch is saved ($R)"
php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l=lead_find("demo_001"); $t=end($l["timeline"]); exit(empty($l["urgent"]) && $t["type"]==="Touch" && $t["body"]==="Called · Smoke touch note" && $l["heat"]===min(100,(int)$argv[1]+8) ? 0 : 1);' "$BEFORE"; ok $? "touches: timeline entry added, urgent cleared, heat lifted by 8"
curl -s -b "$J" "$BASE/lead.php?id=demo_001" | grep -q 'Called · Smoke touch note'; ok $? "touches: new touch appears on the lead page"
[ "$(curl -s -o /dev/null -w '%{http_code}' -b "$J" -H 'Content-Type: application/json' -H 'Accept: application/json' -H "X-CSRF-Token: $CSRF" -d '{"action":"touch","id":"demo_001","kind":"fax"}' "$BASE/save.php")" = 400 ]; ok $? "touches: unknown kind gets 400"
[ "$(curl -s -o /dev/null -w '%{http_code}' -b "$J" -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"action":"touch","id":"demo_001","kind":"met"}' "$BASE/save.php")" = 403 ]; ok $? "touches: missing CSRF token gets 403"
tjson '{"action":"touch","id":"demo_002","kind":"emailed","followup_at":"'"$(date -d '+3 days' +%F)"'"}' >/dev/null
php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l=lead_find("demo_002"); exit(($l["followup_at"] ?? "") === date("Y-m-d", strtotime("+3 days")) ? 0 : 1);'; ok $? "touches: optional follow-up date is saved with the touch"

curl -s -D - -o /dev/null "$BASE/embed.php" | tr -d '\r' | grep -qi '^x-frame-options: DENY'; ok $? "demo off: embed.php refusal cannot be framed"

# ---- First-run setup (configured copy) ----
php "$ROOT/tests/setup_unit_test.php" > "$TMP/setup_unit.txt" 2>&1; ok $? "setup: unit tests (validation, locking, atomic write refusal) pass"
[ "$(code -D - -o /dev/null "$BASE/setup.php" | tr -d '\r' | awk 'tolower($1)=="location:"{print $2}')" = "index.php" ]; ok $? "setup: setup.php is locked on a configured copy (redirects to index.php)"
SCFG_BEFORE="$(sha256sum "$TMP/config.php" | cut -d' ' -f1)"
[ "$(code -X POST --data-urlencode 'business_name=Hijack' "$BASE/setup.php")" = 302 ]; ok $? "setup: POST to setup.php on a configured copy redirects away"
[ "$(sha256sum "$TMP/config.php" | cut -d' ' -f1)" = "$SCFG_BEFORE" ]; ok $? "setup: POST to locked setup.php left config.php unchanged"
# a fresh copy with no config.php sends visitors to setup.php
mkdir -p "$TMP/fresh"
FPORT="${SMOKE_PORT3:-$((PORT+2))}"
(cd "$TMP/fresh" && CRM_CONFIG="$TMP/fresh/config.php" php -S 127.0.0.1:$FPORT -t "$ROOT/public" >"$TMP/server3.log" 2>&1 &) 
for i in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$FPORT/setup.php" && break; sleep 0.2; done
for pg in index.php login.php; do
  [ "$(curl -s -D - -o /dev/null "http://127.0.0.1:$FPORT/$pg" | tr -d '\r' | awk 'tolower($1)=="location:"{print $2}')" = "setup.php" ]; ok $? "setup: fresh copy $pg redirects to setup.php"
done
FJ="$TMP/fj"
FP="$(curl -s -c "$FJ" -b "$FJ" "http://127.0.0.1:$FPORT/setup.php")"
echo "$FP" | grep -q 'Welcome to Tilty 3D'; ok $? "setup: fresh copy shows the setup page"
echo "$FP" | grep -qi 'preview of the Tilty 3D setup'; [ $? -ne 0 ]; ok $? "setup: fresh copy is not labeled as a preview"
FCSRF="$(echo "$FP" | csrf_from)"
[ "$(code -c "$FJ" -b "$FJ" --data-urlencode csrf=bad --data-urlencode 'business_name=X' "http://127.0.0.1:$FPORT/setup.php")" = 403 ]; ok $? "setup: POST without valid CSRF is rejected (403)"
[ ! -f "$TMP/fresh/config.php" ]; ok $? "setup: rejected POST wrote no config.php"
[ "$(code -c "$FJ" -b "$FJ" --data-urlencode "csrf=$FCSRF" --data-urlencode 'business_name=Harbor Care' --data-urlencode record_word_choice=Client --data-urlencode preset=rainbow-sales --data-urlencode 'stage_id[]=new' --data-urlencode 'stage_label[]=New Lead' --data-urlencode 'stage_id[]=' --data-urlencode 'stage_label[]=Quoted' --data-urlencode 'stage_id[]=closed' --data-urlencode 'stage_label[]=Closed' --data-urlencode "password=$PW" --data-urlencode "password_confirm=$PW" --data-urlencode start=sample "http://127.0.0.1:$FPORT/setup.php")" = 302 ]; ok $? "setup: finishing setup redirects to the board"
[ -f "$TMP/fresh/config.php" ]; ok $? "setup: finishing setup wrote config.php"
[ "$(stat -c %a "$TMP/fresh/config.php" 2>/dev/null)" = 640 ]; ok $? "setup: new config.php has mode 640"
FB="$(curl -s -c "$FJ" -b "$FJ" "http://127.0.0.1:$FPORT/index.php?view=board")"
echo "$FB" | grep -q 'Harbor Care' && echo "$FB" | grep -q 'Quoted' && echo "$FB" | grep -q 'Log out'; ok $? "setup: lands signed in with the chosen business name and stages"
CRM_CONFIG="$TMP/fresh/config.php" php -r 'require "'"$ROOT"'/src/bootstrap.php"; exit(count(leads_all()) > 0 ? 0 : 1);'; ok $? "setup: sample data choice loaded sample records"
[ "$(code -b "$FJ" -D - -o /dev/null "http://127.0.0.1:$FPORT/setup.php" | tr -d '\r' | awk 'tolower($1)=="location:"{print $2}')" = "index.php" ]; ok $? "setup: setup.php locks after finishing"
LJ="$TMP/lj"
LCSRF="$(curl -s -c "$LJ" -b "$LJ" "http://127.0.0.1:$FPORT/login.php" | csrf_from)"
curl -s -c "$LJ" -b "$LJ" --data-urlencode "csrf=$LCSRF" --data-urlencode user=admin --data-urlencode "password=$MISMATCH_INPUT" "$BASE/login.php" >/dev/null
curl -s -c "$LJ" -b "$LJ" --data-urlencode "csrf=$LCSRF" --data-urlencode user=admin --data-urlencode "password=$MISMATCH_INPUT" "http://127.0.0.1:$FPORT/login.php" >/dev/null
[ "$(code -b "$LJ" "http://127.0.0.1:$FPORT/index.php")" = 302 ]; ok $? "setup: wrong password cannot sign in after setup"
pkill -f "127.0.0.1:$FPORT -t $ROOT/public" 2>/dev/null
grep -iE 'fatal|warning|notice|deprecated' "$TMP/server3.log" > "$TMP/errs3"; [ ! -s "$TMP/errs3" ]; ok $? "setup: no PHP warnings or errors on the fresh-copy server"

# ---- Photo and file attachments (admin copy) ----
php "$ROOT/tests/attachments_unit_test.php" > "$TMP/att_unit.txt" 2>&1; ok $? "attachments: unit tests (type checks, ids, names, store, delete, limit, demo refusal) pass"
[ -s "$TMP/att_unit.txt" ] && grep -q '^FAIL' "$TMP/att_unit.txt" && sed 's/^/    /' "$TMP/att_unit.txt" >> "$REPORT"
att_ids() { CRM_CONFIG="$1" php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l = lead_find($argv[1]); echo implode(" ", array_column(lead_attachments($l ?? []), "id"));' "$2"; }
att_files() { find "$1/attachments" -type f 2>/dev/null | wc -l; }
php -r '$im = imagecreatetruecolor(60, 40); imagefill($im, 0, 0, imagecolorallocate($im, 230, 190, 110)); imagepng($im, $argv[1]);' "$TMP/up.png"
CRM_CONFIG="$TMP/config.php" php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo attachment_sample_pdf("Smoke", "Test", ["Hello"]);' > "$TMP/up.pdf"
printf '<?php echo 1; ?>' > "$TMP/fake.jpg"
printf 'hello\n' > "$TMP/up.txt"
LEAD_PAGE="$(curl -s -b "$J" "$BASE/lead.php?id=demo_004")"
echo "$LEAD_PAGE" | grep -q 'Photos &amp; Files' && echo "$LEAD_PAGE" | grep -q 'id="attUploadForm"'; ok $? "attachments: lead page shows Photos & Files with the upload form for the admin"
echo "$LEAD_PAGE" | grep -q 'accept=".jpg,.jpeg,.png,.webp,.pdf,.txt'; ok $? "attachments: file picker accepts only jpg, jpeg, png, webp, pdf, txt"
[ "$(code "$BASE/attachment.php?lead=demo_001&id=att_0000000000000000")" = 302 ]; ok $? "attachments: logged-out GET is sent to login (302)"
ANON="$(curl -s -D - "$BASE/attachment.php?lead=demo_001&id=$(att_ids "$TMP/config.php" demo_001 | cut -d' ' -f1)")"
echo "$ANON" | grep -qi '^location: login.php' && ! echo "$ANON" | grep -q 'PNG\|%PDF'; ok $? "attachments: logged-out GET leaks no file bytes"
[ "$(code -H 'Accept: application/json' -F action=upload -F lead=demo_004 -F "file=@$TMP/up.png" "$BASE/attachment.php")" = 401 ]; ok $? "attachments: logged-out upload refused (401)"
[ "$(code -b "$J" -F action=upload -F lead=demo_004 -F "file=@$TMP/up.png" "$BASE/attachment.php")" = 403 ]; ok $? "attachments: upload without CSRF refused (403)"
[ "$(code -b "$J" -F csrf=bad -F action=upload -F lead=demo_004 -F "file=@$TMP/up.png" "$BASE/attachment.php")" = 403 ]; ok $? "attachments: upload with a bad CSRF token refused (403)"
[ "$(code -b "$J" -F "csrf=$CSRF" -F action=upload -F lead=demo_004 -F "file=@$TMP/up.png;type=image/png" "$BASE/save.php")" = 400 ]; ok $? "attachments: other pages still refuse uploads (save.php 400)"
FILES_BEFORE="$(att_files "$TMP/data")"
UP1="$(curl -s -b "$J" -H 'Accept: application/json' -F "csrf=$CSRF" -F action=upload -F lead=demo_004 -F 'note=Tour photo' -F "file=@$TMP/up.png;filename=tour photo.png;type=image/png" "$BASE/attachment.php")"
echo "$UP1" | grep -q '"ok":true'; ok $? "attachments: admin upload of a valid PNG works"
PNG_ID="$(echo "$UP1" | php -r '$j = json_decode(stream_get_contents(STDIN), true); echo $j["attachment"]["id"] ?? "";')"
UP2="$(curl -s -b "$J" -H 'Accept: application/json' -F "csrf=$CSRF" -F action=upload -F lead=demo_004 -F "file=@$TMP/up.pdf;filename=care plan.pdf;type=application/pdf" "$BASE/attachment.php")"
echo "$UP2" | grep -q '"ok":true'; ok $? "attachments: admin upload of a valid PDF works"
PDF_ID="$(echo "$UP2" | php -r '$j = json_decode(stream_get_contents(STDIN), true); echo $j["attachment"]["id"] ?? "";')"
[ "$(att_files "$TMP/data")" = "$((FILES_BEFORE + 2))" ]; ok $? "attachments: two uploaded files are stored on disk"
ls "$TMP/data/attachments/demo_004/" | grep -vqE '^att_[0-9a-f]{16}\.(png|pdf)$'; [ $? -ne 0 ]; ok $? "attachments: files on disk use random opaque names"
[ "$(stat -c %a "$TMP/data/attachments/demo_004")" = 770 ]; ok $? "attachments: lead folder mode is 770"
[ "$(find "$TMP/data/attachments/demo_004" -type f -printf '%m\n' | sort -u)" = 640 ]; ok $? "attachments: stored files mode is 640"
curl -s -b "$J" -D "$TMP/png.h" -o "$TMP/png.out" "$BASE/attachment.php?lead=demo_004&id=$PNG_ID"
cmp -s "$TMP/png.out" "$TMP/up.png"; ok $? "attachments: served PNG matches the upload"
grep -qi '^content-type: image/png' "$TMP/png.h" && grep -qi '^x-content-type-options: nosniff' "$TMP/png.h"; ok $? "attachments: PNG served as image/png with nosniff"
grep -qi '^content-security-policy: default-src' "$TMP/png.h" && grep -qi '^cache-control: private' "$TMP/png.h" && grep -qi '^content-disposition: inline' "$TMP/png.h"; ok $? "attachments: PNG has CSP, private cache and inline disposition"
curl -s -b "$J" -D "$TMP/pdf.h" -o "$TMP/pdf.out" "$BASE/attachment.php?lead=demo_004&id=$PDF_ID"
cmp -s "$TMP/pdf.out" "$TMP/up.pdf" && grep -qi '^content-type: application/pdf' "$TMP/pdf.h" && grep -qi '^x-content-type-options: nosniff' "$TMP/pdf.h"; ok $? "attachments: PDF served back as application/pdf with nosniff"
curl -s -b "$J" -D - -o /dev/null "$BASE/attachment.php?lead=demo_004&id=$PDF_ID&download=1" | grep -qi '^content-disposition: attachment; filename="care plan.pdf"'; ok $? "attachments: download=1 sends the file as a download with its display name"
[ "$(code -b "$J" "$BASE/attachment.php?lead=demo_004&id=../leads")" = 404 ]; ok $? "attachments: path-traversal attachment id gets 404"
[ "$(code -b "$J" --path-as-is "$BASE/attachment.php?lead=..%2F..%2Fdata&id=$PNG_ID")" = 404 ]; ok $? "attachments: path-traversal lead id gets 404"
[ "$(code -b "$J" "$BASE/attachment.php?lead=demo_005&id=$PNG_ID")" = 404 ]; ok $? "attachments: an attachment id from another record gets 404"
BADUP="$(curl -s -o "$TMP/bad.out" -w '%{http_code}' -b "$J" -H 'Accept: application/json' -F "csrf=$CSRF" -F action=upload -F lead=demo_004 -F "file=@$TMP/fake.jpg;filename=photo.jpg;type=image/jpeg" "$BASE/attachment.php")"
[ "$BADUP" = 400 ]; ok $? "attachments: PHP code renamed to .jpg is rejected (400)"
[ "$(code -b "$J" -H 'Accept: application/json' -F "csrf=$CSRF" -F action=upload -F lead=demo_004 -F "file=@$TMP/up.png;filename=pic.svg;type=image/svg+xml" "$BASE/attachment.php")" = 400 ]; ok $? "attachments: .svg upload is rejected (400)"
[ "$(code -b "$J" -H 'Accept: application/json' -F "csrf=$CSRF" -F action=upload -F lead=demo_004 -F "file=@$TMP/up.png;filename=pic.php;type=image/png" "$BASE/attachment.php")" = 400 ]; ok $? "attachments: .php upload is rejected (400)"
head -c 6000000 /dev/zero | tr '\0' 'a' > "$TMP/big.txt"
BIGC="$(curl -s -o /dev/null -w '%{http_code}' -b "$J" -H 'Accept: application/json' -F "csrf=$CSRF" -F action=upload -F lead=demo_004 -F "file=@$TMP/big.txt;type=text/plain" "$BASE/attachment.php")"
[ "$BIGC" = 400 ] || [ "$BIGC" = 413 ]; ok $? "attachments: oversized file is rejected ($BIGC)"
[ "$(att_files "$TMP/data")" = "$((FILES_BEFORE + 2))" ]; ok $? "attachments: rejected uploads stored nothing"
LP4="$(curl -s -b "$J" "$BASE/lead.php?id=demo_004")"
echo "$LP4" | grep -q 'tour photo.png' && echo "$LP4" | grep -q 'care plan.pdf' && echo "$LP4" | grep -q 'Tour photo'; ok $? "attachments: lead page lists the uploaded photo and PDF with the caption"
echo "$LP4" | grep -q 'Added photo: tour photo.png'; ok $? "attachments: timeline shows the added photo"
curl -s -b "$J" "$BASE/index.php?view=board" | grep -q 'class="attBadge"'; ok $? "attachments: board cards show the paperclip count"
curl -s -b "$J" "$BASE/index.php" | grep -q '"attachments":\[{"id":"att_'; ok $? "attachments: board data carries attachment lists for the Library"
# standard form upload (no JavaScript) redirects back to the lead page
FORMC="$(curl -s -o /dev/null -w '%{http_code}' -b "$J" -c "$J" -F "csrf=$CSRF" -F action=upload -F lead=demo_004 -F "file=@$TMP/up.txt;type=text/plain" "$BASE/attachment.php")"
[ "$FORMC" = 302 ]; ok $? "attachments: plain form upload redirects back to the lead page (302)"
TXT_ID="$(CRM_CONFIG="$TMP/config.php" php -r 'require "'"$ROOT"'/src/bootstrap.php"; foreach (lead_attachments(lead_find("demo_004")) as $a) { if ($a["ext"] === "txt") echo $a["id"]; }')"
curl -s -b "$J" -D "$TMP/txt.h" -o /dev/null "$BASE/attachment.php?lead=demo_004&id=$TXT_ID"
grep -qi '^content-type: text/plain' "$TMP/txt.h" && grep -qi '^x-content-type-options: nosniff' "$TMP/txt.h"; ok $? "attachments: TXT served as text/plain with nosniff"
DELC="$(curl -s -b "$J" -H 'Accept: application/json' -F "csrf=$CSRF" -F action=delete -F lead=demo_004 -F "id=$TXT_ID" "$BASE/attachment.php")"
echo "$DELC" | grep -q '"ok":true'; ok $? "attachments: admin delete works"
[ "$(att_files "$TMP/data")" = "$((FILES_BEFORE + 2))" ]; ok $? "attachments: delete removed the file from disk"
curl -s -b "$J" "$BASE/lead.php?id=demo_004" | grep -q 'Removed file: up.txt'; ok $? "attachments: timeline shows the removed file"
[ "$(code -b "$J" -H 'Accept: application/json' -F "csrf=$CSRF" -F action=delete -F lead=demo_004 -F "id=$PNG_ID" "$BASE/attachment.php")" = 200 ]; ok $? "attachments: admin deletes the PNG"
[ "$(code -b "$J" -H 'Accept: application/json' -F "csrf=$CSRF" -F action=delete -F lead=demo_004 -F "id=$PDF_ID" "$BASE/attachment.php")" = 200 ]; ok $? "attachments: admin deletes the PDF"
[ "$(att_files "$TMP/data")" = "$FILES_BEFORE" ] && [ ! -d "$TMP/data/attachments/demo_004" ]; ok $? "attachments: deleted files and the empty lead folder are gone"

LOGOUT_OK=$(code -b "$J" -c "$J" --data-urlencode "csrf=$CSRF" "$BASE/logout.php"); [ "$LOGOUT_OK" = 302 ]; ok $? "logout"
[ "$(code -b "$J" "$BASE/index.php")" = 302 ]; ok $? "board locked again after logout"
[ "$(code "$BASE/embed.php")" = 403 ]; ok $? "demo off: embed.php is closed (403), so real data is never public"
# ---- Demo mode ON: separate config, data folder and server ----
PORT2="${SMOKE_PORT2:-$((PORT+1))}"; BASE2="http://127.0.0.1:$PORT2"
cat > "$TMP/config_demo.php" <<PHP
<?php
\$c = require '$TMP/config.php';
\$c['demo_mode'] = true;
\$c['data_dir'] = '$TMP/data_demo';
\$c['demo_max_leads'] = 8;
\$c['demo_max_text'] = 200;
\$c['demo_writes_per_10min'] = 40;
\$c['demo_logins_per_hour'] = 8;
\$c['embed_frame_ancestors'] = 'https://example.com https://*.example.com https://bad.example.com/path javascript:alert(1)';
return \$c;
PHP
CRM_CONFIG="$TMP/config_demo.php" php "$ROOT/tools/seed_demo.php" "$PRESET" >/dev/null; ok $? "demo on: seed demo data"
SEEDCOUNT="$(CRM_CONFIG="$TMP/config_demo.php" php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo count(leads_all());')"
DEMOCAP=$((SEEDCOUNT+2)) # cap sits 2 above the seeded count, so the demo can still add records before it fills up
sed -i "s|\$c\['demo_max_leads'\] = 8;|\$c['demo_max_leads'] = $DEMOCAP;|" "$TMP/config_demo.php"
grep -q "demo_max_leads'] = $DEMOCAP;" "$TMP/config_demo.php"; ok $? "demo on: record cap set to seeded count + 2 ($DEMOCAP)"
CRM_CONFIG="$TMP/config_demo.php" php -S 127.0.0.1:$PORT2 -t "$ROOT/public" >"$TMP/server2.log" 2>&1 &
SRV2=$!
for i in $(seq 1 30); do curl -s -o /dev/null "$BASE2/login.php" && break; sleep 0.2; done
c2() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
LP="$(curl -s "$BASE2/login.php")"
echo "$LP" | grep -q 'Try the demo'; ok $? "demo on: login page shows Try the demo"
# auto demo entry: a logged-out visitor opening the board lands straight in the demo
AJ3="$TMP/aj3"
[ "$(c2 -D - -o /dev/null "$BASE2/index.php" | tr -d '\r' | awk 'tolower($1)=="location:"{print $2}')" = "index.php?view=tilty3d" ]; ok $? "demo on: logged-out board visit redirects to index.php?view=tilty3d"
[ "$(curl -s -c "$AJ3" -b "$AJ3" -L -o "$TMP/auto.html" -w '%{http_code} %{url_effective}' "$BASE2/index.php")" = "200 $BASE2/index.php?view=tilty3d" ]; ok $? "demo on: logged-out visit ends on the board (200, index.php?view=tilty3d)"
grep -q 'demoBanner' "$TMP/auto.html"; ok $? "demo on: auto-entered visitor is a demo visitor (demo banner)"
for v in board tilty tilty3d; do
  [ "$(c2 -D - -o /dev/null "$BASE2/index.php?view=$v" | tr -d '\r' | awk 'tolower($1)=="location:"{print $2}')" = "index.php?view=$v" ]; ok $? "demo on: logged-out ?view=$v keeps that view"
done
[ "$(c2 -D - -o /dev/null "$BASE2/index.php?view=bogus" | tr -d '\r' | awk 'tolower($1)=="location:"{print $2}')" = "index.php?view=tilty3d" ]; ok $? "demo on: unknown ?view falls back to tilty3d"
grep -q "URLSearchParams(location.search).get('view')" "$TMP/auto.html"; ok $? "views: ?view= is read before the page paints"
[ "$(c2 -b "$AJ3" "$BASE2/admin.php")" = 403 ]; ok $? "demo on: auto-entered visitor gets 403 on admin.php"
[ "$(c2 "$BASE2/login.php")" = 200 ]; ok $? "demo on: login.php still shows the login form"
# embed: no login, no cookie, no redirect, frameable only by the listed sites
EMB="$TMP/embed.html"; EH="$TMP/embed.hdr"
[ "$(curl -s -D "$EH" -o "$EMB" -w '%{http_code}' "$BASE2/embed.php")" = 200 ]; ok $? "embed: cookie-free request returns 200 with no redirect"
grep -qi '^set-cookie' "$EH"; [ $? -ne 0 ]; ok $? "embed: sets no cookie"
grep -qi '^location:' "$EH"; [ $? -ne 0 ]; ok $? "embed: sends no redirect"
grep -qi '^x-frame-options' "$EH"; [ $? -ne 0 ]; ok $? "embed: no X-Frame-Options header (frame-ancestors decides)"
grep -i '^content-security-policy' "$EH" | tr -d '\r' | grep -q "frame-ancestors 'self' https://example.com https://\*.example.com\$"; ok $? "embed: frame-ancestors lists 'self' and the configured sites, and drops invalid entries"
grep -qi '^content-security-policy:.*script-src .self.' "$EH"; ok $? "embed: CSP allows only its own scripts"
grep -q 'id="crmData"' "$EMB" && grep -q 'assets/embed.js' "$EMB"; ok $? "embed: page has its data and script"
grep -qE 'demoBanner|id="tweak|id="viewSeg|Log out|csrf' "$EMB"; [ $? -ne 0 ]; ok $? "embed: no header, toolbar, tweak panel, banner or CSRF token"
grep -qE 'demo_00[1-6]' "$EMB" && ! grep -qiE '"note"|"phone"|"email"|"summary"|555-01' "$EMB"; ok $? "embed: sends records but no notes, phones or emails"
[ "$(c2 "$BASE2/assets/embed.js")" = 200 ] && [ "$(c2 "$BASE2/assets/embed.css")" = 200 ]; ok $? "embed: script and stylesheet are served"
grep -q 'IntersectionObserver' "$ROOT/public/assets/embed.js" && grep -q 'visibilitychange' "$ROOT/public/assets/embed.js" && grep -q 'prefers-reduced-motion' "$ROOT/public/assets/embed.js"; ok $? "embed: pauses off screen or hidden and respects reduced motion"
[ "$(c2 -X POST "$BASE2/embed.php")" = 405 ]; ok $? "embed: POST is refused (405), read-only"
curl -s -D - -o /dev/null "$BASE2/login.php" | tr -d '\r' | grep -qi '^x-frame-options: DENY'; ok $? "embed: every other page still sends X-Frame-Options: DENY"
echo "$LP" | grep -q 'fake data and it resets nightly'; ok $? "demo on: banner says fake data, resets nightly"
echo "$LP" | grep -q 'name="password"'; ok $? "demo on: admin login form still there"
# admin login still works
AJ="$TMP/aj"; AC="$(curl -s -c "$AJ" -b "$AJ" "$BASE2/login.php" | csrf_from)"
[ "$(c2 -c "$AJ" -b "$AJ" --data-urlencode "csrf=$AC" --data-urlencode user=admin --data-urlencode "password=$PW" "$BASE2/login.php")" = 302 ]; ok $? "demo on: admin password login still works"
[ "$(c2 -b "$AJ" "$BASE2/admin.php")" = 200 ]; ok $? "demo on: admin can open status page"
curl -s -b "$AJ" "$BASE2/admin.php" | grep -q 'ON (public demo'; ok $? "demo on: status page shows demo mode"
# demo sign-in without a password
DJ2="$TMP/dj2"; DC="$(curl -s -c "$DJ2" -b "$DJ2" "$BASE2/login.php" | csrf_from)"
[ "$(c2 -c "$DJ2" -b "$DJ2" --data-urlencode "csrf=$DC" --data-urlencode action=demo "$BASE2/login.php")" = 302 ]; ok $? "demo on: Try the demo signs in (302)"
[ "$(c2 -b "$DJ2" "$BASE2/index.php")" = 200 ]; ok $? "demo user sees the board"
BD="$(curl -s -b "$DJ2" "$BASE2/index.php")"
echo "$BD" | grep -q 'demoBanner'; ok $? "demo banner on the board"
echo "$BD" | grep -q 'href="admin.php"'; [ $? -ne 0 ]; ok $? "demo user has no Status link"
DCS="$(echo "$BD" | grep -o 'name="csrf-token" content="[0-9a-f]*"' | sed 's/.*content="//; s/"//')"
dpost() { curl -s -b "$DJ2" -H 'Content-Type: application/json' -H "X-CSRF-Token: $DCS" -d "$1" "$BASE2/save.php"; }
dpost "{\"action\":\"status\",\"id\":\"demo_002\",\"status\":\"$LAST_STAGE\"}" | grep -q '"ok":true'; ok $? "demo user can move a card"
dpost '{"action":"note","id":"demo_002","note":"Demo note"}' | grep -q '"ok":true'; ok $? "demo user can edit a card note"
[ "$(c2 -b "$DJ2" --data-urlencode "csrf=$DCS" --data-urlencode action=add_note --data-urlencode id=demo_002 --data-urlencode "body=Timeline from demo" "$BASE2/save.php")" = 303 ]; ok $? "demo user can add a timeline note"
dpost '{"action":"urgent","id":"demo_003"}' | grep -q '"ok":true'; ok $? "demo user can toggle urgent"

# demo visitors: same validation, same CSRF, same rate limits
dpost "{\"action\":\"followup\",\"id\":\"demo_004\",\"followup_at\":\"$(date -d '+3 days' +%Y-%m-%d)\"}" | grep -q '"ok":true'; ok $? "demo user can set a follow-up date"
[ "$(c2 -b "$DJ2" -H 'Content-Type: application/json' -H "X-CSRF-Token: $DCS" -d '{"action":"followup","id":"demo_004","followup_at":"2026-02-30"}' "$BASE2/save.php")" = 400 ]; ok $? "demo user: invalid follow-up date is refused (400)"
[ "$(c2 -b "$DJ2" -H 'Content-Type: application/json' -H "X-CSRF-Token: $DCS" -d '{"action":"followup","id":"demo_004","followup_at":"2030-01-01xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"}' "$BASE2/save.php")" = 400 ]; ok $? "demo user: over-long follow-up text is refused (400), not trimmed into a date"
[ "$(c2 -b "$DJ2" -H 'Content-Type: application/json' -d '{"action":"followup","id":"demo_004","followup_at":"2030-01-01"}' "$BASE2/save.php")" = 403 ]; ok $? "demo user: follow-up without CSRF token is refused (403)"
dpost '{"action":"heat","id":"demo_004","status":"'"$(CRM_CONFIG="$TMP/config_demo.php" php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo array_keys(pipeline()["stages"])[1];')"'","heat":64}' | grep -q '"ok":true'; ok $? "demo user can move a card on the Tilty slope (heat action allowed)"
[ "$(c2 -b "$DJ2" -H 'Content-Type: application/json' -H "X-CSRF-Token: $DCS" -d '{"action":"heat","id":"demo_004","heat":105}' "$BASE2/save.php")" = 400 ]; ok $? "demo user: out-of-range heat is refused (400)"
[ "$(c2 -b "$DJ2" -H 'Content-Type: application/json' -H "X-CSRF-Token: $DCS" -d '{"action":"heat","id":"demo_004","heat":"100000000000"}' "$BASE2/save.php")" = 400 ]; ok $? "demo user: over-long heat text is refused (400)"
[ "$(c2 -b "$DJ2" -H 'Content-Type: application/json' -d '{"action":"heat","id":"demo_004","heat":50}' "$BASE2/save.php")" = 403 ]; ok $? "demo user: heat without CSRF token is refused (403)"
dpost '{"action":"followup","id":"demo_004","followup_at":null}' | grep -q '"ok":true'; ok $? "demo user can clear a follow-up date"
# admin-only things are closed to the demo user
[ "$(c2 -b "$DJ2" "$BASE2/admin.php")" = 403 ]; ok $? "demo user gets 403 on admin.php"
[ "$(c2 -b "$DJ2" -H 'Content-Type: application/json' -H "X-CSRF-Token: $DCS" -d '{"action":"delete","id":"demo_001"}' "$BASE2/save.php")" = 403 ]; ok $? "demo user cannot run other actions (403)"
[ "$(c2 -b "$DJ2" -H 'Content-Type: application/json' -H "X-CSRF-Token: $DCS" -d '{"action":"set_password","password":"x"}' "$BASE2/save.php")" = 403 ]; ok $? "demo user cannot change a password (403)"
for u in config.php src/config.php data_demo/leads.json tools/reset_demo.php; do # PHP's built-in server falls back to index.php for unknown paths (nginx answers 404); either way no file content may leak
B="$(curl -s "$BASE2/$u")"; [ "$(c2 "$BASE2/$u")" != 200 ] && ! echo "$B" | grep -qE 'password_hash|<\?php'; ok $? "not served: /$u"; done
# Twilio stays off in demo mode even though a token and URL are configured
SIG="$(php -r 'require "'"$ROOT"'/src/bootstrap.php"; echo twilio_signature_for($argv[1], ["From"=>"+12135550177","Body"=>"x"], $argv[2]);' "$BASE2/webhooks/twilio_sms.php" "$TOKEN")"
[ "$(c2 -H "X-Twilio-Signature: $SIG" --data-urlencode From=+12135550177 --data-urlencode Body=x "$BASE2/webhooks/twilio_sms.php")" = 404 ]; ok $? "demo on: Twilio webhook stays off (404) even with a valid signature"
# caps
LONG="$(php -r 'echo str_repeat("a", 5000);')"
dpost "{\"action\":\"note\",\"id\":\"demo_004\",\"note\":\"$LONG\"}" >/dev/null
CONFIG_PATH="$TMP/config_demo.php"
CRM_CONFIG="$CONFIG_PATH" php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l=lead_find("demo_004"); exit(mb_strlen($l["note"]) <= 200 && mb_strlen($l["note"]) > 0 ? 0 : 1);'; ok $? "note length is capped (200 in this test)"
N1="$(dpost '{"action":"create","name":"Cap Test 1"}')"; echo "$N1" | grep -q '"ok":true'; ok $? "demo user can create a record"
for i in 2 3; do dpost "{\"action\":\"create\",\"name\":\"Cap Test $i\"}" >/dev/null; done
[ "$(c2 -b "$DJ2" -H 'Content-Type: application/json' -H "X-CSRF-Token: $DCS" -d '{"action":"create","name":"Over the cap"}' "$BASE2/save.php")" = 409 ]; ok $? "record count is capped (409 at the cap)"
# XSS: hostile input must come back escaped on every page
XSS='<script>alert(1)</script><img src=x onerror=alert(2)>"'"'"'><svg onload=alert(3)>'
dpost "$(php -r 'echo json_encode(["action"=>"update","id"=>"demo_001","name"=>$argv[1],"company"=>$argv[1],"email"=>$argv[1],"phone"=>$argv[1],"summary"=>$argv[1],"note"=>$argv[1]]);' "$XSS")" >/dev/null
curl -s -o /dev/null -b "$DJ2" --data-urlencode "csrf=$DCS" --data-urlencode action=add_note --data-urlencode id=demo_001 --data-urlencode "body=$XSS" "$BASE2/save.php"
curl -s -o /dev/null -b "$DJ2" --data-urlencode "csrf=$DCS" --data-urlencode action=add_contact --data-urlencode id=demo_001 --data-urlencode "contact_name=$XSS" --data-urlencode "contact_role=$XSS" --data-urlencode "contact_phone=$XSS" "$BASE2/save.php"
PAGES="$(curl -s -b "$DJ2" "$BASE2/index.php"; curl -s -b "$DJ2" "$BASE2/lead.php?id=demo_001"; curl -s -b "$DJ2" "$BASE2/inbox.php")"
echo "$PAGES" | grep -qE '<script>alert|<img src=x|<svg onload|onerror=alert\(2\)>'; [ $? -ne 0 ]; ok $? "XSS: no raw script, img or svg from user input in board, lead or inbox pages"
echo "$PAGES" | grep -q '&lt;script&gt;alert(1)&lt;/script&gt;'; ok $? "XSS: hostile text is shown escaped"
TX="$(curl -s -b "$DJ2" "$BASE2/today.php")"
echo "$TX" | grep -q '"ok":true'; ok $? "today: demo visitor can read the Today list"
echo "$TX" | grep -q '<script>\|<img\|<svg'; [ $? -ne 0 ]; ok $? "today: hostile name has no raw < in the Today JSON"
echo "$TX" | grep -q 'script'; ok $? "today: hostile name is carried as JSON text"
echo "$TX" | grep -o '"tel":"[^"]*"' | grep -vE '^"tel":"[0-9+]*"$'; [ $? -ne 0 ]; ok $? "today: hostile phone gives digits-only tel in the Today JSON"
echo "$PAGES" | grep -o 'href="\(tel\|sms\):[^"]*"' | grep -vE '^href="(tel|sms):[0-9+]*"$' | grep -q .; [ $? -ne 0 ]; ok $? "XSS: tel/sms links contain only digits"
# rate limits (last, because they lock the test address out)
LIM=0; for i in $(seq 1 60); do r="$(c2 -b "$DJ2" -H 'Content-Type: application/json' -H "X-CSRF-Token: $DCS" -d '{"action":"urgent","id":"demo_003"}' "$BASE2/save.php")"; [ "$r" = 429 ] && { LIM=1; break; }; done; [ "$LIM" = 1 ]; ok $? "write rate limit returns 429"
LIMIT_HIT=0; for i in $(seq 1 12); do J3="$TMP/j3_$i"; C3="$(curl -s -c "$J3" -b "$J3" "$BASE2/login.php" | csrf_from)"; curl -s -c "$J3" -b "$J3" --data-urlencode "csrf=$C3" --data-urlencode action=demo "$BASE2/login.php" | grep -q 'Too many demo sign-ins' && { LIMIT_HIT=1; break; }; done; [ "$LIMIT_HIT" = 1 ]; ok $? "demo sign-in rate limit shows a message"
CRM_CONFIG="$CONFIG_PATH" php -r '$_SERVER["REMOTE_ADDR"]="test-address-a"; require "'"$ROOT"'/src/bootstrap.php"; $a=0; for($i=0;$i<10;$i++){ if(rate_limit_ok("unit",5,60)) $a++; } $_SERVER["REMOTE_ADDR"]="test-address-b"; exit($a===5 && rate_limit_ok("unit",5,60) ? 0 : 1);'; ok $? "per-address rate limit: 5 of 10 allowed, other address unaffected"
grep -q '127.0.0.1' "$TMP/data_demo/ratelimit.json"; [ $? -ne 0 ]; ok $? "rate-limit file stores no raw IP addresses"
# ---- Photo and file attachments (demo) ----
DS_ID="$(att_ids "$TMP/config_demo.php" demo_001 | cut -d' ' -f1)"
[ -n "$DS_ID" ]; ok $? "attachments: demo Rivera has sample attachments"
curl -s -b "$DJ2" -D "$TMP/ds.h" -o "$TMP/ds.out" "$BASE2/attachment.php?lead=demo_001&id=$DS_ID"
[ "$(head -c 8 "$TMP/ds.out" | od -An -tx1 | tr -d ' \n')" = "89504e470d0a1a0a" ] && grep -qi '^x-content-type-options: nosniff' "$TMP/ds.h"; ok $? "attachments: demo visitor can view a read-only sample photo (200, nosniff)"
[ "$(code "$BASE2/attachment.php?lead=demo_001&id=$DS_ID")" = 302 ]; ok $? "attachments: logged-out demo attachment GET is sent to login (302)"
DLP="$(curl -s -b "$DJ2" "$BASE2/lead.php?id=demo_001")"
echo "$DLP" | grep -q 'Demo preview' && echo "$DLP" | grep -q 'sample files are read-only'; ok $? "attachments: demo lead page shows the read-only notice"
echo "$DLP" | grep -q 'id="attUploadForm"\|>Delete<'; [ $? -ne 0 ]; ok $? "attachments: demo lead page has no upload or delete controls"
DFILES="$(find "$TMP/data_demo/attachments" -type f | sort | xargs -r sha256sum | sha256sum)"
DLEADS="$(sha256sum < "$TMP/data_demo/leads.json")"
DUP="$(curl -s -o "$TMP/dup.out" -w '%{http_code}' -b "$DJ2" -H 'Accept: application/json' -F "csrf=$DCS" -F action=upload -F lead=demo_001 -F "file=@$TMP/up.png;type=image/png" "$BASE2/attachment.php")"
[ "$DUP" = 403 ] && grep -q 'Demo mode is read-only' "$TMP/dup.out"; ok $? "attachments: demo upload is blocked (403) with the read-only message"
DDEL="$(curl -s -o "$TMP/ddel.out" -w '%{http_code}' -b "$DJ2" -H 'Accept: application/json' -F "csrf=$DCS" -F action=delete -F lead=demo_001 -F "id=$DS_ID" "$BASE2/attachment.php")"
[ "$DDEL" = 403 ]; ok $? "attachments: demo delete is blocked (403)"
[ "$(find "$TMP/data_demo/attachments" -type f | sort | xargs -r sha256sum | sha256sum)" = "$DFILES" ] && [ "$(sha256sum < "$TMP/data_demo/leads.json")" = "$DLEADS" ]; ok $? "attachments: blocked demo upload and delete changed nothing"

# nightly reset restores the seeded data, clears limits
CRM_CONFIG="$CONFIG_PATH" php "$ROOT/tools/reset_demo.php" >/dev/null; ok $? "reset_demo.php runs when demo is on"
CRM_CONFIG="$CONFIG_PATH" php -r 'require "'"$ROOT"'/src/bootstrap.php"; $a=leads_all(); $bad=array_filter($a, fn($l)=>!preg_match("/^demo_\d+$/",$l["id"]) || strpos($l["name"],"<")!==false); exit(count($a)==(int)$argv[1] && !$bad ? 0 : 1);' "$SEEDCOUNT"; ok $? "reset removed visitor changes and restored the seeded records"
[ "$(find "$TMP/data_demo/attachments" -type f | wc -l)" -ge 4 ]; ok $? "attachments: reset restored the sample attachment files"
CRM_CONFIG="$CONFIG_PATH" php -r 'require "'"$ROOT"'/src/bootstrap.php"; $l=lead_find("demo_004"); exit(($l["followup_at"] ?? "") === date("Y-m-d", strtotime("+2 days")) ? 0 : 1);'; ok $? "reset restored the seeded follow-up dates, dated from today"
C4="$(curl -s -c "$TMP/j4" -b "$TMP/j4" "$BASE2/login.php" | csrf_from)"
[ "$(c2 -c "$TMP/j4" -b "$TMP/j4" --data-urlencode "csrf=$C4" --data-urlencode action=demo "$BASE2/login.php")" = 302 ]; ok $? "demo sign-in works again after reset (limits cleared)"
# demo preview of setup never writes
DCFG_BEFORE="$(sha256sum "$TMP/config_demo.php" | cut -d' ' -f1)"; DDATA_BEFORE="$(cat "$TMP/data_demo/leads.json" | sha256sum)"
SJ="$TMP/sj"
SP="$(curl -s -c "$SJ" -b "$SJ" "$BASE2/setup.php")"
echo "$SP" | grep -q 'Preview of the Tilty 3D setup page' && echo "$SP" | grep -q 'Finish saves nothing'; ok $? "setup: demo shows the labeled setup preview"
SS="$(echo "$SP" | csrf_from)"
SPOST="$(curl -s -c "$SJ" -b "$SJ" --data-urlencode "csrf=$SS" --data-urlencode 'business_name=Demo Change' --data-urlencode record_word_choice=Client --data-urlencode preset=care-placement --data-urlencode 'stage_label[]=A' --data-urlencode 'stage_label[]=B' --data-urlencode "password=$PREVIEW_INPUT" --data-urlencode "password_confirm=$PREVIEW_INPUT" --data-urlencode start=empty "$BASE2/setup.php")"
echo "$SPOST" | grep -q 'nothing was saved or changed'; ok $? "setup: demo preview Finish explains that nothing was saved"
[ "$(sha256sum "$TMP/config_demo.php" | cut -d' ' -f1)" = "$DCFG_BEFORE" ] && [ "$(sha256sum < "$TMP/data_demo/leads.json")" = "$DDATA_BEFORE" ]; ok $? "setup: demo preview Finish wrote no settings or data"

DL="$(c2 -b "$DJ2" -c "$DJ2" --data-urlencode "csrf=$DCS" "$BASE2/logout.php")"; [ "$DL" = 302 ]; ok $? "demo user can log out"
grep -iE 'fatal|warning|notice|deprecated' "$TMP/server2.log" > "$TMP/errs2"; [ ! -s "$TMP/errs2" ]; ok $? "no PHP warnings or errors in demo server log"
[ -s "$TMP/errs2" ] && sed 's/^/    /' "$TMP/errs2" >> "$REPORT"

grep -iE 'fatal|warning|notice|deprecated' "$TMP/server.log" > "$TMP/errs" ; [ ! -s "$TMP/errs" ]; ok $? "no PHP warnings or errors in server log"
[ -s "$TMP/errs" ] && sed 's/^/    /' "$TMP/errs" >> "$REPORT"

log ""; log "PASSED=$PASS FAILED=$FAIL"
[ "$FAIL" = 0 ] && log "STATUS=PASS" || log "STATUS=FAIL"
sha256sum "$REPORT" | awk '{print "REPORT_SHA256=" $1}' >> "$REPORT"
echo "$REPORT"
[ "$FAIL" = 0 ] && echo PASS || { echo "FAIL ($FAIL)"; exit 1; }
