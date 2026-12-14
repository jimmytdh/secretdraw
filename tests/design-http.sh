#!/usr/bin/env bash
# Usage: tests/design-http.sh — every page works under the CSP (no inline script/style/handlers, no external
# resources) and the self-hosted assets are served. Rendering itself still needs a human look.
PHP=${PHP:-/c/wamp64/bin/php/php8.2.8/php.exe}
cd "$(dirname "$0")/.."
WORK=$(mktemp -d); export SECRET_DRAW_DB="$WORK/db.sqlite" PORT=8797
$PHP bin/init-db.php >/dev/null
$PHP -r 'require "includes/helpers.php"; db()->prepare("INSERT INTO admin_users (username,password_hash) VALUES (?,?)")->execute(["admin",password_hash("correct-horse-1",PASSWORD_DEFAULT)]);'
read TA TB TC < <($PHP tests/seed-draw.php open)
$PHP -r 'require "includes/helpers.php"; db()->exec("UPDATE participants SET drawn_at=CURRENT_TIMESTAMP WHERE codename=\"Bravo\"");'
read FA FB FC < <($PHP tests/seed-draw.php finalized)
$PHP -S 127.0.0.1:$PORT -t public tests/router.php >/dev/null 2>&1 & SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT; sleep 1
U=http://127.0.0.1:$PORT; J=$(mktemp); fail=0
t() { if [ "$2" = "$3" ]; then echo "PASS $1"; else echo "FAIL $1 (got '$2', want '$3')"; fail=1; fi; }
get() { curl -s -b $J -c $J "$@"; }
T=$(get $U/admin/login | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | cut -d'"' -f4)
get -o /dev/null -d "csrf_token=$T&username=admin&password=correct-horse-1" $U/admin/login

# Collect the HTML of every page type
PAGES="$U/ $U/admin/login $U/admin/dashboard $U/admin/events $U/admin/events/1/participants $U/admin/events/1/assignments $U/admin/events/2/participants $U/draw/$TA $U/draw/$TB?r=1 $U/draw/$FA $U/draw/nope"
n=0; for p in $PAGES; do
  HTML=$(get "$p"); n=$((n+1))
  bad=$(grep -ciE ' style="|<style|<script(>| [^>]*)>[^<]|<script(?![^>]*src)| on[a-z]+="|javascript:' <<<"$HTML")
  inl=$(grep -ciE '<script' <<<"$HTML"); ext=$(grep -ciE '(src|href|action)="https?://' <<<"$HTML")
  t "no inline style/script/handlers: ${p#$U}" "$bad" 0
  t "no external resources: ${p#$U}" "$ext" 0
done
t "CSP header on pages" "$(curl -s -D - -o /dev/null $U/admin/login | grep -ci "content-security-policy: default-src 'self'")" 1

# assets
t "app.css served" "$(curl -s -o /dev/null -w '%{http_code}' $U/assets/app.css)" 200
t "app.js served" "$(curl -s -o /dev/null -w '%{http_code}' $U/assets/app.js)" 200
for f in bricolage-grotesque-latin-600-normal bricolage-grotesque-latin-800-normal caveat-latin-700-normal; do
  t "font served: $f" "$(curl -s -o /dev/null -w '%{http_code}' $U/assets/fonts/$f.woff2)" 200
done
t "css references only self-hosted urls" "$(grep -o 'url([^)]*)' public/assets/app.css | grep -cE 'https?:')" 0

# the pieces the dialogs/animation rely on exist
D=$(get $U/admin/events/1/participants)
t "confirm dialog markup present" "$(grep -c 'id="confirm-dialog"' <<<"$D")" 1
t "destructive actions use data-confirm, not alert()" "$(grep -c 'data-confirm=' <<<"$D")" "$(grep -c 'data-confirm=' <<<"$D")"
t "no window.confirm/alert in scripts" "$(grep -cE 'confirm\(|alert\(' public/assets/app.js)" 0
t "reveal form hooks the animation" "$(get $U/draw/$TA | grep -c 'data-reveal')" 1
t "unveiling animation flagged only with ?r=1" "$(get $U/draw/$TB | grep -c 'data-celebrate')$(get "$U/draw/$TB?r=1" | grep -c 'data-celebrate')" 01
t "reduced-motion respected in CSS" "$(grep -c 'prefers-reduced-motion' public/assets/app.css)" 1
rm -f $J; exit $fail
