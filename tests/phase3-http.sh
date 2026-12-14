#!/usr/bin/env bash
# Usage: tests/phase3-http.sh — end-to-end event/participant admin flow against php -S on a throwaway DB.
PHP=${PHP:-/c/wamp64/bin/php/php8.2.8/php.exe}
cd "$(dirname "$0")/.."
export SECRET_DRAW_DB="$(mktemp -u).sqlite" PORT=8766
$PHP -r 'require "includes/helpers.php"; db()->exec(file_get_contents(config("database")["schema"]));
  db()->prepare("INSERT INTO admin_users (username,password_hash) VALUES (?,?)")->execute(["admin",password_hash("correct-horse-1",PASSWORD_DEFAULT)]);'
$PHP -S 127.0.0.1:$PORT -t public tests/router.php >/dev/null 2>&1 & SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT; sleep 1
U=http://127.0.0.1:$PORT; J=$(mktemp); fail=0
t() { if [ "$2" = "$3" ]; then echo "PASS $1"; else echo "FAIL $1 (got '$2', want '$3')"; fail=1; fi; }
has() { if grep -q -- "$3" <<<"$2"; then echo "PASS $1"; else echo "FAIL $1 (missing '$3')"; fail=1; fi; }
code() { curl -s -o /dev/null -w '%{http_code}' -b $J -c $J "$@"; }
get() { curl -s -b $J -c $J "$@"; }
csrf() { get "$1" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | cut -d'"' -f4; }
sql() { $PHP -r 'require "includes/helpers.php"; $s=db()->query($argv[1]); echo $s? $s->fetchColumn() : "";' "$1" 2>/dev/null; }

t "events page requires login" "$(curl -s -o /dev/null -w '%{http_code}' $U/admin/events)" 302
T=$(csrf $U/admin/login)
code -d "csrf_token=$T&username=admin&password=correct-horse-1" $U/admin/login >/dev/null
T=$(csrf $U/admin/events)

has "empty event name rejected" "$(get -d "csrf_token=$T&event_name=" $U/admin/events)" "Event name is required"
t "event create redirects" "$(code -d "csrf_token=$T&event_name=Office+Draw&description=Dec" $U/admin/events)" 302
t "event stored as draft" "$(sql "SELECT status FROM events WHERE id=1")" draft
has "event listed" "$(get $U/admin/events)" "Office Draw"

P=$U/admin/events/1/participants
T=$(csrf $P)
t "add without csrf rejected" "$(code -d 'real_name=A&codename=B' $P)" 403
code -d "csrf_token=$T&real_name=Ana&codename=Panda&wishlist[1]=Mug&wishlist[2]=Book&wishlist[3]=Pen" $P >/dev/null
PAGE=$(get $P)
LINK=$(grep -o 'id="newlink" readonly value="[^"]*"' <<<"$PAGE" | cut -d'"' -f4)
TOKEN=${LINK##*/}
has "link shown once after add" "$PAGE" "/draw/"
t "link not shown on reload" "$(get $P | grep -c 'id="newlink"')" 0
t "DB stores sha256 hash of token" "$(sql "SELECT token_hash FROM participants WHERE id=1")" "$($PHP -r 'echo hash("sha256",$argv[1]);' $TOKEN)"
t "raw token not in database file" "$(grep -c "$TOKEN" "$SECRET_DRAW_DB")" 0
t "raw token not in audit log" "$(sql "SELECT COUNT(*) FROM audit_log WHERE detail LIKE '%$TOKEN%'")" 0
t "3 wishlist rows saved" "$(sql "SELECT COUNT(*) FROM wishlists WHERE participant_id=1")" 3

has "duplicate codename rejected" "$(get -d "csrf_token=$T&real_name=Bob&codename=panda" $P)" "already has that codename"
t "duplicate not inserted" "$(sql "SELECT COUNT(*) FROM participants")" 1
has "output is HTML-escaped" "$(code -d "csrf_token=$T&real_name=<b>x</b>&codename=Xss" $P >/dev/null; get $P)" "&lt;b&gt;x&lt;/b&gt;"
sql "DELETE FROM participants WHERE codename='Xss'" >/dev/null

T=$(csrf $P)
code -d "csrf_token=$T&real_name=Ana+B&codename=Panda&wishlist[1]=Cup" $U/admin/participants/1/update >/dev/null
t "update saved" "$(sql "SELECT real_name FROM participants WHERE id=1")" "Ana B"
t "update replaced wishlist" "$(sql "SELECT COUNT(*) FROM wishlists WHERE participant_id=1")" 1
OLDH=$(sql "SELECT token_hash FROM participants WHERE id=1")
t "regenerate without csrf rejected" "$(code -X POST $U/admin/participants/1/regenerate-token)" 403
code -d "csrf_token=$T" $U/admin/participants/1/regenerate-token >/dev/null
t "regenerate changes hash" "$([ "$(sql "SELECT token_hash FROM participants WHERE id=1")" != "$OLDH" ] && echo yes)" yes
has "new link displayed" "$(get $P)" 'id="newlink"'
t "delete without csrf rejected" "$(code -X POST $U/admin/participants/1/delete)" 403

# edit event
T=$(csrf $U/admin/events/1/edit)
code -d "csrf_token=$T&event_name=Renamed" $U/admin/events/1/edit >/dev/null
t "event edit saved" "$(sql "SELECT event_name FROM events WHERE id=1")" Renamed

# lock after finalize
sql "UPDATE events SET status='finalized' WHERE id=1" >/dev/null
T=$(csrf $P)
code -d "csrf_token=$T&real_name=Late&codename=Late" $P >/dev/null
t "no add when finalized" "$(sql "SELECT COUNT(*) FROM participants")" 1
code -d "csrf_token=$T&real_name=Hax&codename=Panda" $U/admin/participants/1/update >/dev/null
t "no update when finalized" "$(sql "SELECT real_name FROM participants WHERE id=1")" "Ana B"
code -d "csrf_token=$T" $U/admin/participants/1/delete >/dev/null
t "no delete when finalized" "$(sql "SELECT COUNT(*) FROM participants")" 1
code -d "csrf_token=$T&event_name=Hax" $U/admin/events/1/edit >/dev/null
t "no event edit when finalized" "$(sql "SELECT event_name FROM events WHERE id=1")" Renamed
t "link regeneration still allowed when finalized" "$(code -d "csrf_token=$T" $U/admin/participants/1/regenerate-token)" 302
t "unknown participant 404" "$(code -d "csrf_token=$T" $U/admin/participants/999/delete)" 404

# close
code -d "csrf_token=$T" $U/admin/events/1/close >/dev/null
t "cannot close finalized event" "$(sql "SELECT status FROM events WHERE id=1")" finalized
sql "UPDATE events SET status='open' WHERE id=1" >/dev/null
code -d "csrf_token=$T" $U/admin/events/1/close >/dev/null
t "open event closes" "$(sql "SELECT status FROM events WHERE id=1")" closed
H=$(sql "SELECT token_hash FROM participants WHERE id=1")
code -d "csrf_token=$T" $U/admin/participants/1/regenerate-token >/dev/null
t "no regeneration when closed" "$(sql "SELECT token_hash FROM participants WHERE id=1")" "$H"
t "audit entries written" "$([ "$(sql "SELECT COUNT(*) FROM audit_log WHERE action IN ('event_create','participant_add','participant_update','token_regenerate','event_close')")" -ge 5 ] && echo yes)" yes
rm -f $J
exit $fail
