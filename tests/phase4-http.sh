#!/usr/bin/env bash
# Usage: tests/phase4-http.sh — generate/open flow through the admin UI on php -S.
PHP=${PHP:-/c/wamp64/bin/php/php8.2.8/php.exe}
cd "$(dirname "$0")/.."
export SECRET_DRAW_DB="$(mktemp -u).sqlite" PORT=8767
$PHP -r 'require "includes/helpers.php"; db()->exec(file_get_contents(config("database")["schema"]));
  db()->prepare("INSERT INTO admin_users (username,password_hash) VALUES (?,?)")->execute(["admin",password_hash("correct-horse-1",PASSWORD_DEFAULT)]);'
$PHP -S 127.0.0.1:$PORT -t public tests/router.php >/dev/null 2>&1 & SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT; sleep 1
U=http://127.0.0.1:$PORT; J=$(mktemp); fail=0
t() { if [ "$2" = "$3" ]; then echo "PASS $1"; else echo "FAIL $1 (got '$2', want '$3')"; fail=1; fi; }
code() { curl -s -o /dev/null -w '%{http_code}' -b $J -c $J "$@"; }
get() { curl -s -b $J -c $J "$@"; }
csrf() { get "$1" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | cut -d'"' -f4; }
sql() { $PHP -r 'require "includes/helpers.php"; $s=db()->query($argv[1]); echo $s? $s->fetchColumn() : "";' "$1" 2>/dev/null; }

T=$(csrf $U/admin/login); code -d "csrf_token=$T&username=admin&password=correct-horse-1" $U/admin/login >/dev/null
T=$(csrf $U/admin/events); code -d "csrf_token=$T&event_name=Draw" $U/admin/events >/dev/null
P=$U/admin/events/1/participants; T=$(csrf $P)
add() { code -d "csrf_token=$T&real_name=$1&codename=$2&wishlist[1]=a&wishlist[2]=b&wishlist[3]=$3" $P >/dev/null; }
add Ana A c; add Bob B c; add Cy C ""

t "generate without csrf rejected" "$(code -X POST $U/admin/events/1/generate-assignments)" 403
code -d "csrf_token=$T" $U/admin/events/1/generate-assignments >/dev/null
t "incomplete wishlist: stays draft" "$(sql "SELECT status FROM events WHERE id=1")" draft
t "incomplete wishlist: no recipients saved" "$(sql "SELECT COUNT(recipient_id) FROM participants")" 0

T=$(csrf $P); code -d "csrf_token=$T&real_name=Cy&codename=C&wishlist[1]=a&wishlist[2]=b&wishlist[3]=c" $U/admin/participants/3/update >/dev/null
t "open before finalize refused" "$(code -d "csrf_token=$T" $U/admin/events/1/open >/dev/null; sql "SELECT status FROM events WHERE id=1")" draft
code -d "csrf_token=$T" $U/admin/events/1/generate-assignments >/dev/null
t "finalized" "$(sql "SELECT status FROM events WHERE id=1")" finalized
t "3 recipients saved" "$(sql "SELECT COUNT(recipient_id) FROM participants")" 3
t "no self-assignment" "$(sql "SELECT COUNT(*) FROM participants WHERE recipient_id=id")" 0
t "every participant received once" "$(sql "SELECT COUNT(DISTINCT recipient_id) FROM participants")" 3
BEFORE=$(sql "SELECT group_concat(recipient_id) FROM (SELECT recipient_id FROM participants ORDER BY id)")
for i in 1 2 3; do code -d "csrf_token=$T" $U/admin/events/1/generate-assignments >/dev/null; done
t "repeated generate does not change assignments" "$(sql "SELECT group_concat(recipient_id) FROM (SELECT recipient_id FROM participants ORDER BY id)")" "$BEFORE"
t "audit entry for generation (once)" "$(sql "SELECT COUNT(*) FROM audit_log WHERE action='assignments_generated'")" 1

t "open without csrf rejected" "$(code -X POST $U/admin/events/1/open)" 403
code -d "csrf_token=$T" $U/admin/events/1/open >/dev/null
t "event opened" "$(sql "SELECT status FROM events WHERE id=1")" open
t "unknown event 404" "$(code -d "csrf_token=$T" $U/admin/events/99/generate-assignments)" 404
rm -f $J; exit $fail
