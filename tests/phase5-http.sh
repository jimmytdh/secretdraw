#!/usr/bin/env bash
# Usage: tests/phase5-http.sh — participant draw flow over HTTP (incl. concurrent reveals) on php -S.
PHP=${PHP:-/c/wamp64/bin/php/php8.2.8/php.exe}
cd "$(dirname "$0")/.."
export SECRET_DRAW_DB="$(mktemp -u).sqlite"
$PHP -r 'require "includes/helpers.php"; db()->exec(file_get_contents(config("database")["schema"]));'
# Note: php -S on Windows is single-threaded, so the "concurrent" requests are serialized; true overlap needs Apache/FPM.
export PORT=8778
$PHP -S 127.0.0.1:$PORT -t public tests/router.php >/dev/null 2>&1 & SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT; sleep 1
U=http://127.0.0.1:$PORT; fail=0
t() { if [ "$2" = "$3" ]; then echo "PASS $1"; else echo "FAIL $1 (got '$2', want '$3')"; fail=1; fi; }
has() { if grep -q -- "$3" <<<"$2"; then echo "PASS $1"; else echo "FAIL $1 (missing '$3')"; fail=1; fi; }
hasnt() { if grep -q -- "$3" <<<"$2"; then echo "FAIL $1 (found '$3')"; fail=1; else echo "PASS $1"; fi; }
sql() { $PHP -r 'require "includes/helpers.php"; $s=db()->query($argv[1]); echo $s? $s->fetchColumn() : "";' "$1" 2>/dev/null; }

read TA TB TC < <($PHP tests/seed-draw.php open)
LA=$U/draw/$TA; J=$(mktemp)
tok() { curl -s -b $J -c $J "$1" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | cut -d'"' -f4; }

PAGE=$(curl -s -b $J -c $J $LA)
REC=$(sql "SELECT r.codename FROM participants g JOIN participants r ON r.id=g.recipient_id WHERE g.codename='Alpha'")
has   "welcome shows own codename" "$PAGE" "Hello, Alpha"
has   "reveal button shown" "$PAGE" "Reveal my recipient"
hasnt "no recipient name in source before reveal" "$PAGE" "$REC"
hasnt "no wishlist data in source before reveal" "$PAGE" "-one"
hasnt "no real names in source" "$PAGE" "Real "
HDR=$(curl -s -D - -o /dev/null $LA)
has   "Referrer-Policy: no-referrer" "${HDR,,}" "referrer-policy: no-referrer"
has   "Cache-Control: no-store" "${HDR,,}" "cache-control: no-store"

t "reveal without csrf rejected" "$(curl -s -o /dev/null -w '%{http_code}' -b $J -c $J -X POST $LA/reveal)" 403
t "still not drawn" "$(sql "SELECT drawn_at IS NULL FROM participants WHERE codename='Alpha'")" 1

T=$(tok $LA)
t "reveal redirects" "$(curl -s -o /dev/null -w '%{http_code}' -b $J -c $J -d "csrf_token=$T" $LA/reveal)" 302
t "drawn_at recorded" "$(sql "SELECT drawn_at IS NOT NULL FROM participants WHERE codename='Alpha'")" 1
PAGE=$(curl -s -b $J -c $J $LA)
has "result shows recipient codename" "$PAGE" "$REC"
has "result shows recipient wishlist" "$PAGE" "$REC-two"
hasnt "result hides own wishlist" "$PAGE" "Alpha-one"
hasnt "result hides real names" "$PAGE" "Real "
hasnt "result has no reveal button" "$PAGE" "Reveal my recipient"
STAMP=$(sql "SELECT drawn_at FROM participants WHERE codename='Alpha'")
sleep 1; curl -s -o /dev/null -b $J -c $J -d "csrf_token=$T" $LA/reveal
t "replayed reveal keeps first timestamp" "$(sql "SELECT drawn_at FROM participants WHERE codename='Alpha'")" "$STAMP"
has "new device (no cookie) sees same result" "$(curl -s $LA)" "$REC-two"

# concurrent reveals for Bravo: 12 parallel POSTs sharing one session
LB=$U/draw/$TB; JB=$(mktemp); TB_CSRF=$(curl -s -b $JB -c $JB $LB | grep -o 'name="csrf_token" value="[^"]*"' | cut -d'"' -f4)
RECB_BEFORE=$(sql "SELECT recipient_id FROM participants WHERE codename='Bravo'")
PIDS=; for i in $(seq 1 12); do curl -s -o /dev/null -b $JB -d "csrf_token=$TB_CSRF" $LB/reveal & PIDS="$PIDS $!"; done; wait $PIDS
t "concurrent reveals: exactly one drawn_at" "$(sql "SELECT COUNT(drawn_at) FROM participants WHERE codename='Bravo'")" 1
t "concurrent reveals: assignment unchanged" "$(sql "SELECT recipient_id FROM participants WHERE codename='Bravo'")" "$RECB_BEFORE"

# invalid tokens
t "bad token -> 404" "$(curl -s -o /dev/null -w '%{http_code}' $U/draw/not-a-token)" 404
t "unknown valid-format token -> 404" "$(curl -s -o /dev/null -w '%{http_code}' $U/draw/$(printf 'f%.0s' $(seq 64)))" 404
BAD=$(curl -s $U/draw/$(printf 'e%.0s' $(seq 64)))
has "invalid page is generic" "$BAD" "Link not valid"
hasnt "invalid page leaks no event data" "$BAD" "Draw Test"

# regenerated link kills the old one
$PHP -r 'require "includes/helpers.php"; require "includes/participants.php"; participant_regenerate_token((int)db()->query("SELECT id FROM participants WHERE codename=\"Charlie\"")->fetchColumn());'
t "old link dead after regeneration" "$(curl -s -o /dev/null -w '%{http_code}' $U/draw/$TC)" 404

# event states
read FA FB FC < <(SECRET_DRAW_DB=$SECRET_DRAW_DB $PHP tests/seed-draw.php finalized)
has "finalized: not-open message" "$(curl -s $U/draw/$FA)" "hasn't opened yet"
hasnt "finalized: no reveal button" "$(curl -s $U/draw/$FA)" "Reveal my recipient"
sql "UPDATE events SET status='closed' WHERE id=1" >/dev/null
has "closed + drawn: result still visible" "$(curl -s $LA)" "$REC-two"
read CA CB CC < <($PHP tests/seed-draw.php closed)
has "closed + not drawn: closed message" "$(curl -s $U/draw/$CA)" "event is closed"
JC=$(mktemp); curl -s -o /dev/null -b $JC -c $JC $U/draw/$CA
t "closed + not drawn: cannot reveal" "$(curl -s -o /dev/null -w '%{http_code}' -b $JC -c $JC -d "csrf_token=x" $U/draw/$CA/reveal)" 403
t "closed event: still nobody drawn" "$(sql "SELECT COUNT(*) FROM participants WHERE event_id=3 AND drawn_at IS NOT NULL")" 0

# rate limit (10 failures per window; some already used above)
for i in $(seq 1 12); do c=$(curl -s -o /dev/null -w '%{http_code}' $U/draw/$(printf '%064d' $i | tr 0 d)); done
t "invalid-token flood gets 429" "$c" 429
rm -f $J $JB $JC; exit $fail
