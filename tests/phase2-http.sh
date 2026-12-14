#!/usr/bin/env bash
# Usage: tests/phase2-http.sh  — end-to-end auth checks against php -S on a throwaway DB.
PHP=${PHP:-/c/wamp64/bin/php/php8.2.8/php.exe}
cd "$(dirname "$0")/.."
export SECRET_DRAW_DB="$(mktemp -u).sqlite" PORT=8765
$PHP -r 'require "includes/helpers.php"; db()->exec(file_get_contents(config("database")["schema"]));
  db()->prepare("INSERT INTO admin_users (username,password_hash) VALUES (?,?)")->execute(["admin",password_hash("correct-horse-1",PASSWORD_DEFAULT)]);'
$PHP -S 127.0.0.1:$PORT -t public tests/router.php >/dev/null 2>&1 & SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT; sleep 1
U=http://127.0.0.1:$PORT; J=$(mktemp); fail=0
t() { if [ "$2" = "$3" ]; then echo "PASS $1"; else echo "FAIL $1 (got $2, want $3)"; fail=1; fi; }
code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
tok() { curl -s -b $J -c $J $U/admin/login | grep -o 'name="csrf_token" value="[^"]*"' | cut -d'"' -f4; }

t "dashboard redirects when logged out" "$(code $U/admin/dashboard)" 302
T=$(tok)
t "login without csrf rejected" "$(code -b $J -c $J -d 'username=admin&password=correct-horse-1' $U/admin/login)" 403
t "wrong password stays on login (200)" "$(code -b $J -c $J -d "csrf_token=$T&username=admin&password=bad" $U/admin/login)" 200
t "good login redirects" "$(code -b $J -c $J -d "csrf_token=$T&username=admin&password=correct-horse-1" $U/admin/login)" 302
t "dashboard accessible after login" "$(code -b $J $U/admin/dashboard)" 200
t "cookie is HttpOnly" "$(grep -c '#HttpOnly_' $J)" 1
T2=$(curl -s -b $J -c $J $U/admin/dashboard | grep -o 'name="csrf_token" value="[^"]*"' | cut -d'"' -f4)
t "logout without csrf rejected" "$(code -b $J -c $J -X POST $U/admin/logout)" 403
t "logout ok" "$(code -b $J -c $J -d "csrf_token=$T2" $U/admin/logout)" 302
t "dashboard blocked after logout" "$(code -b $J $U/admin/dashboard)" 302
rm -f $J
# rate limit: 10 failures total from this IP, the 11th attempt is blocked (3 failures already above counted: 1 wrong pw)
J=$(mktemp); T=$(tok)
for i in $(seq 1 12); do c=$(code -b $J -c $J -d "csrf_token=$T&username=admin&password=bad$i" $U/admin/login); done
t "rate limited after repeated failures" "$c" 429
exit $fail
