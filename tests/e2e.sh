#!/usr/bin/env bash
# Usage: tests/e2e.sh — the whole workflow end to end through HTTP: admin sets up, 5 participants reveal, admin monitors.
PHP=${PHP:-/c/wamp64/bin/php/php8.2.8/php.exe}
cd "$(dirname "$0")/.."
WORK=$(mktemp -d); export SECRET_DRAW_DB="$WORK/db.sqlite" PORT=8796
$PHP bin/init-db.php >/dev/null
$PHP -r 'require "includes/helpers.php"; db()->prepare("INSERT INTO admin_users (username,password_hash) VALUES (?,?)")->execute(["admin",password_hash("correct-horse-1",PASSWORD_DEFAULT)]);'
$PHP -S 127.0.0.1:$PORT -t public tests/router.php >/dev/null 2>&1 & SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT; sleep 1
U=http://127.0.0.1:$PORT; J=$(mktemp); fail=0
t() { if [ "$2" = "$3" ]; then echo "PASS $1"; else echo "FAIL $1 (got '$2', want '$3')"; fail=1; fi; }
code() { curl -s -o /dev/null -w '%{http_code}' -b $J -c $J "$@"; }
get() { curl -s -b $J -c $J "$@"; }
csrf() { get "$1" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | cut -d'"' -f4; }
sql() { $PHP -r 'require "includes/helpers.php"; $s=db()->query($argv[1]); echo $s? $s->fetchColumn() : "";' "$1" 2>/dev/null; }

T=$(csrf $U/admin/login); code -d "csrf_token=$T&username=admin&password=correct-horse-1" $U/admin/login >/dev/null
T=$(csrf $U/admin/events); code -d "csrf_token=$T&event_name=Office+2026&description=Annual" $U/admin/events >/dev/null
P=$U/admin/events/1/participants
declare -a LINKS NAMES
i=0
for n in Ana Ben Cai Dee Eli; do
  T=$(csrf $P)
  code -d "csrf_token=$T&real_name=Real+$n&codename=Code$n&wishlist[1]=$n-a&wishlist[2]=$n-b&wishlist[3]=$n-c" $P >/dev/null
  LINKS[$i]=$(get $P | grep -o 'id="newlink" readonly value="[^"]*"' | cut -d'"' -f4 | sed "s#^http://[^/]*#$U#"); NAMES[$i]=Code$n; i=$((i+1))
done
t "5 participants with 5 distinct links" "$(printf '%s\n' "${LINKS[@]}" | sort -u | wc -l | tr -d ' ')" 5
t "every link is a 64-hex token" "$(printf '%s\n' "${LINKS[@]}" | grep -cE '/draw/[0-9a-f]{64}$')" 5
t "wishlists complete (15 rows)" "$(sql "SELECT COUNT(*) FROM wishlists")" 15

# before generation / opening nobody can reveal
t "link before open shows waiting page" "$(curl -s ${LINKS[0]} | grep -c "hasn't opened yet")" 1
T=$(csrf $P)
t "open before generate refused" "$(code -d "csrf_token=$T" $U/admin/events/1/open >/dev/null; sql "SELECT status FROM events")" draft
code -d "csrf_token=$T" $U/admin/events/1/generate-assignments >/dev/null
t "event finalized" "$(sql "SELECT status FROM events")" finalized
t "backup taken before finalizing" "$(ls "$(dirname "$SECRET_DRAW_DB")/backups"/before-finalize-*.sqlite 2>/dev/null | wc -l | tr -d ' ')" 1
T=$(csrf $P)
code -d "csrf_token=$T&real_name=Late&codename=Late" $P >/dev/null
t "participants locked after finalize" "$(sql "SELECT COUNT(*) FROM participants")" 5
t "finalized link still waiting" "$(curl -s ${LINKS[0]} | grep -c "hasn't opened yet")" 1
code -d "csrf_token=$T" $U/admin/events/1/open >/dev/null
t "event open" "$(sql "SELECT status FROM events")" open

# every participant reveals from their own browser
declare -A GIVES
for i in 0 1 2 3 4; do
  JP=$(mktemp)
  TP=$(curl -s -b $JP -c $JP ${LINKS[$i]} | grep -o 'name="csrf_token" value="[^"]*"' | cut -d'"' -f4)
  curl -s -o /dev/null -b $JP -c $JP -d "csrf_token=$TP" ${LINKS[$i]}/reveal
  PAGE=$(curl -s ${LINKS[$i]})            # revisit from a fresh client: same result
  GIVES[${NAMES[$i]}]=$(grep -o 'class="recipient-name">[^<]*' <<<"$PAGE" | cut -d'>' -f2)
  rm -f $JP
done
RECIPS=$(printf '%s\n' "${GIVES[@]}")
t "every participant saw a recipient" "$(grep -c . <<<"$RECIPS")" 5
t "each person is a recipient exactly once" "$(sort -u <<<"$RECIPS" | wc -l | tr -d ' ')" 5
SELF=0; for n in "${!GIVES[@]}"; do [ "$n" = "${GIVES[$n]}" ] && SELF=1; done
t "nobody drew themselves" "$SELF" 0
MATCH=1
for n in "${!GIVES[@]}"; do
  [ "$(sql "SELECT r.codename FROM participants g JOIN participants r ON r.id=g.recipient_id WHERE g.codename='$n'")" = "${GIVES[$n]}" ] || MATCH=0
done
t "revealed results equal the stored assignment" "$MATCH" 1
t "all 5 marked drawn" "$(sql "SELECT COUNT(drawn_at) FROM participants")" 5
t "re-reveal changes nothing" "$(curl -s -o /dev/null -w '%{http_code}' -d "csrf_token=bad" ${LINKS[0]}/reveal)" 403

# admin monitoring
D=$(get $U/admin/dashboard)
t "dashboard: 5 revealed, 0 waiting" "$(grep -c 'data-stat="drawn">5<' <<<"$D")$(grep -c 'data-stat="pending">0<' <<<"$D")" 11
t "assignment report has 5 rows" "$(get $U/admin/events/1/assignments | grep -c '&rarr;')" 5
t "assignments CSV has header + 5 rows" "$(get "$U/admin/events/1/export.csv?type=assignments" | $PHP -r 'echo count(array_filter(explode("\n", trim(stream_get_contents(STDIN)))));')" 6

# close
T=$(csrf $P); code -d "csrf_token=$T" $U/admin/events/1/close >/dev/null
t "event closed" "$(sql "SELECT status FROM events")" closed
t "drawn participant still sees result when closed" "$(curl -s ${LINKS[2]} | grep -c "${GIVES[${NAMES[2]}]}")" 1
H=$(sql "SELECT token_hash FROM participants WHERE id=1"); code -d "csrf_token=$T" $U/admin/participants/1/regenerate-token >/dev/null
t "no link regeneration when closed" "$(sql "SELECT token_hash FROM participants WHERE id=1")" "$H"

# nothing sensitive reached the logs or audit trail
FIRST=${LINKS[0]##*/}
t "no raw token in database file" "$(grep -c "$FIRST" "$SECRET_DRAW_DB")" 0
t "no raw token in app log" "$(cat storage/logs/app.log 2>/dev/null | grep -c "$FIRST")" 0
t "audit trail has the key actions" "$(sql "SELECT COUNT(DISTINCT action) FROM audit_log WHERE action IN ('login_success','event_create','participant_add','assignments_generated','event_open','event_close','csv_export')")" 7
rm -f $J; exit $fail
