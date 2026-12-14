#!/usr/bin/env bash
# Usage: tests/phase6-http.sh — admin monitoring, filters and CSV export over HTTP on php -S.
PHP=${PHP:-/c/wamp64/bin/php/php8.2.8/php.exe}
cd "$(dirname "$0")/.."
export SECRET_DRAW_DB="$(mktemp -u).sqlite" PORT=8779
$PHP -r 'require "includes/helpers.php"; db()->exec(file_get_contents(config("database")["schema"]));
  db()->prepare("INSERT INTO admin_users (username,password_hash) VALUES (?,?)")->execute(["admin",password_hash("correct-horse-1",PASSWORD_DEFAULT)]);'
$PHP -S 127.0.0.1:$PORT -t public tests/router.php >/dev/null 2>&1 & SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT; sleep 1
U=http://127.0.0.1:$PORT; J=$(mktemp); fail=0
t() { if [ "$2" = "$3" ]; then echo "PASS $1"; else echo "FAIL $1 (got '$2', want '$3')"; fail=1; fi; }
has() { if grep -q -- "$3" <<<"$2"; then echo "PASS $1"; else echo "FAIL $1 (missing '$3')"; fail=1; fi; }
hasnt() { if grep -q -- "$3" <<<"$2"; then echo "FAIL $1 (found '$3')"; fail=1; else echo "PASS $1"; fi; }
code() { curl -s -o /dev/null -w '%{http_code}' -b $J -c $J "$@"; }
get() { curl -s -b $J -c $J "$@"; }
sql() { $PHP -r 'require "includes/helpers.php"; $s=db()->query($argv[1]); echo $s? $s->fetchColumn() : "";' "$1" 2>/dev/null; }

read TA TB TC < <($PHP tests/seed-draw.php open)       # event 1, open, Alpha/Bravo/Charlie
$PHP tests/seed-draw.php finalized >/dev/null            # event 2
$PHP -r 'require "includes/helpers.php"; require "includes/events.php"; event_create(["name"=>"Draft Ev","description"=>""]);' # event 3 (draft)
sql "UPDATE participants SET drawn_at=CURRENT_TIMESTAMP WHERE codename IN ('Alpha') AND event_id=1" >/dev/null

t "dashboard needs login" "$(curl -s -o /dev/null -w '%{http_code}' $U/admin/dashboard)" 302
t "assignments needs login" "$(curl -s -o /dev/null -w '%{http_code}' $U/admin/events/1/assignments)" 302
t "csv needs login" "$(curl -s -o /dev/null -w '%{http_code}' $U/admin/events/1/export.csv)" 302
T=$(get $U/admin/login | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | cut -d'"' -f4)
code -d "csrf_token=$T&username=admin&password=correct-horse-1" $U/admin/login >/dev/null

D=$(get $U/admin/dashboard)
has "dashboard total participants (6)" "$D" 'data-stat="participants">6<'
has "dashboard drawn (1)" "$D" 'data-stat="drawn">1<'
has "dashboard pending (5)" "$D" 'data-stat="pending">5<'
has "dashboard lists events" "$D" "Draw Test"
t "dashboard counts equal DB" "$(sql "SELECT COUNT(*)||'/'||COUNT(drawn_at) FROM participants")" "6/1"

A=$(get $U/admin/events/1/assignments)
REC=$(sql "SELECT r.real_name FROM participants g JOIN participants r ON r.id=g.recipient_id WHERE g.codename='Alpha'")
has "assignment page shows giver" "$A" "Real Alpha"
has "assignment page shows recipient real name" "$A" "$REC"
t "assignment page lists each giver once" "$(grep -o '&rarr;' <<<"$A" | wc -l | tr -d ' ')" 3
has "assignment page shows recipient wishlist" "$A" "-three"
t "assignments refused for draft event" "$(code $U/admin/events/3/assignments)" 302
has "…with a message" "$(get -L $U/admin/events/3/assignments)" "not been generated"

P=$(get "$U/admin/events/1/participants?status=drawn")
has   "filter drawn: includes drawn" "$P" "Real Alpha"
hasnt "filter drawn: excludes pending" "$P" "Real Bravo"
P=$(get "$U/admin/events/1/participants?q=brav")
has   "search finds Bravo" "$P" "Real Bravo"
hasnt "search excludes others" "$P" "Real Alpha"
has   "empty search says no match" "$(get "$U/admin/events/1/participants?q=zzzz")" "No participants match"
has   "link status shown" "$(get $U/admin/events/1/participants)" "Used (viewable)"

# CSV
sql "UPDATE participants SET real_name='Quote \"Q\", Comma' || char(10) || 'Line2' WHERE codename='Bravo'" >/dev/null
sql "UPDATE participants SET real_name='=HYPERLINK(\"x\")' WHERE codename='Charlie'" >/dev/null
HDR=$(curl -s -D - -o /dev/null -b $J $U/admin/events/1/export.csv?type=assignments | tr 'A-Z' 'a-z')
has "csv content-type" "$HDR" "content-type: text/csv"
has "csv attachment" "$HDR" 'content-disposition: attachment; filename="event-1-assignments.csv"'
CSV=$(get "$U/admin/events/1/export.csv?type=assignments")
$PHP tests/csv-check.php <<<"$CSV" > /tmp/csvinfo.txt
t "csv: BOM, 4 rows (header+3), 9 cols" "$(grep -o 'bom=[0-9] rows=[0-9]* cols=[0-9]*' /tmp/csvinfo.txt)" "bom=1 rows=4 cols=9"
t "csv: quotes/commas/newlines round-trip" "$(grep -o 'multiline=[0-9]' /tmp/csvinfo.txt)" "multiline=1"
t "csv: formula cell neutralized" "$(grep -o 'formula=[0-9]' /tmp/csvinfo.txt)" "formula=1"
has "participants csv" "$(get "$U/admin/events/1/export.csv?type=participants")" "Real name"
t "unknown csv type 404" "$(code "$U/admin/events/1/export.csv?type=secrets")" 404
t "assignments csv refused for draft" "$(code "$U/admin/events/3/export.csv?type=assignments")" 302
t "csv for unknown event 404" "$(code "$U/admin/events/99/export.csv")" 404
t "csv exports audited" "$(sql "SELECT COUNT(*) FROM audit_log WHERE action='csv_export'")" 3
hasnt "csv has no tokens/hashes" "$CSV" "$TA"
rm -f $J /tmp/csvinfo.txt; exit $fail
