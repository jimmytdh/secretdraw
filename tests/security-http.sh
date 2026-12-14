#!/usr/bin/env bash
# Usage: tests/security-http.sh — private files not served, production HTTPS/headers/errors, deploy checker.
PHP=${PHP:-/c/wamp64/bin/php/php8.2.8/php.exe}
cd "$(dirname "$0")/.."
TMPDB="$(mktemp -u).sqlite"; export SECRET_DRAW_DB="$TMPDB"
$PHP bin/init-db.php >/dev/null
$PHP -r 'require "includes/helpers.php"; db()->prepare("INSERT INTO admin_users (username,password_hash) VALUES (?,?)")->execute(["admin",password_hash("correct-horse-1",PASSWORD_DEFAULT)]);'
fail=0; PIDS=""
trap 'for p in $PIDS; do kill $p 2>/dev/null; done' EXIT
t() { if [ "$2" = "$3" ]; then echo "PASS $1"; else echo "FAIL $1 (got '$2', want '$3')"; fail=1; fi; }
has() { if grep -qi -- "$3" <<<"$2"; then echo "PASS $1"; else echo "FAIL $1 (missing '$3')"; fail=1; fi; }
hasnt() { if grep -qi -- "$3" <<<"$2"; then echo "FAIL $1 (found '$3')"; fail=1; else echo "PASS $1"; fi; }
serve() { # port, env assignments...
  local port=$1; shift
  env "$@" $PHP -S 127.0.0.1:$port -t public tests/router.php >/dev/null 2>&1 & PIDS="$PIDS $!"; sleep 1; }
code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }

# ---------- development server, docroot = public/ ----------
serve 8791 APP_ENV=development
U=http://127.0.0.1:8791
for path in /storage/secret-draw.sqlite /config/app.php /config/database.php /includes/helpers.php /database/schema.sql \
            /bin/backup.php /tests/phase1.php /docs/README.md /.git/config; do
  t "not served: $path" "$(code $U$path)" 404
done
for path in "/..%2fstorage/secret-draw.sqlite" "/%2e%2e/config/app.php" "/admin/../../config/app.php" "/..\config\app.php"; do
  c=$(code --path-as-is "$U$path"); if [ "$c" = 404 ] || [ "$c" = 400 ]; then echo "PASS traversal blocked: $path"; else echo "FAIL traversal $path -> $c"; fail=1; fi
done
BAD=$(find public -type f \( -name '*.sqlite' -o -name '*.db' -o -name '*.env' -o -name '*.log' -o -name '*.sql' -o -name '*.bak' \))
# php -S falls back to public/index.php for unknown directory-style URLs; make sure that is all it serves
hasnt "storage/backups/ shows no listing or files" "$(curl -s $U/storage/backups/)" "\.sqlite"
t "no database/log/env/sql files under public/" "$BAD" ""
t "storage/.htaccess denies access" "$(cat storage/.htaccess)" "Require all denied"
HDR=$(curl -s -D - -o /dev/null $U/admin/login)
has "X-Content-Type-Options" "$HDR" "x-content-type-options: nosniff"
has "X-Frame-Options" "$HDR" "x-frame-options: DENY"
has "Content-Security-Policy: self only" "$HDR" "content-security-policy: default-src 'self'"
hasnt "no HSTS over plain http in development" "$HDR" "strict-transport-security"

# ---------- production: HTTPS enforcement ----------
PROD="APP_ENV=production APP_URL=https://draw.example.test APP_SECRET=0123456789abcdef0123456789abcdef SECRET_DRAW_DB=$TMPDB"
serve 8792 $PROD; P=http://127.0.0.1:8792
R=$(curl -s -D - -o /dev/null $P/admin/login)
has "production: plain HTTP -> 301" "$R" "HTTP/1.1 301"
has "production: redirects to APP_URL, keeps path" "$R" "location: https://draw.example.test/admin/login"
has "production: forged X-Forwarded-Proto ignored without TRUST_PROXY" "$(curl -s -D - -o /dev/null -H 'X-Forwarded-Proto: https' $P/admin/login)" "HTTP/1.1 301"
has "production: forged Host can't change redirect target" "$(curl -s -D - -o /dev/null -H 'Host: evil.test' $P/admin/login)" "location: https://draw.example.test/"
serve 8793 $PROD TRUST_PROXY=1; Q=http://127.0.0.1:8793
R=$(curl -s -D - -o /dev/null -H 'X-Forwarded-Proto: https' $Q/admin/login)
has "trusted proxy: HTTPS request served (200)" "$R" "HTTP/1.1 200"
has "HSTS sent over HTTPS" "$R" "strict-transport-security: max-age=31536000"
has "session cookie is Secure" "$R" "set-cookie: .*secure"
has "session cookie is HttpOnly" "$R" "set-cookie: .*httponly"
has "session cookie is SameSite" "$R" "set-cookie: .*samesite=lax"
serve 8794 APP_ENV=production SECRET_DRAW_DB=$TMPDB
R=$(curl -s -w ' [%{http_code}]' http://127.0.0.1:8794/admin/login)
has "production without APP_URL fails closed" "$R" "\[500\]"
hasnt "…without leaking details" "$R" "APP_URL"

# production errors are generic and don't leak paths
serve 8795 APP_ENV=production APP_URL=https://draw.example.test TRUST_PROXY=1 SECRET_DRAW_DB=/nonexistent/dir/x.sqlite
B=$(curl -s -w ' [%{http_code}]' -H 'X-Forwarded-Proto: https' http://127.0.0.1:8795/)
has "broken DB in production: generic 500" "$B" "Service unavailable"
hasnt "…no SQL error text" "$B" "SQLSTATE"
hasnt "…no filesystem paths" "$B" "nonexistent"

# participant links use APP_URL, not the Host header
L=$(env APP_URL=https://draw.example.test HTTP_HOST=evil.test $PHP -r 'require "includes/helpers.php"; echo base_url();')
t "base_url ignores Host header when APP_URL set" "$L" "https://draw.example.test"

# ---------- deploy checker ----------
$PHP bin/check-deploy.php >/dev/null 2>&1; t "check-deploy FAILs on a development config" "$?" 1
OUT=$(env $PROD $PHP bin/check-deploy.php http://127.0.0.1:8792 2>&1); RC=$?
t "check-deploy passes on a production config (live probe incl. redirect)" "$RC" 0
has "check-deploy probed private paths" "$OUT" "/storage/secret-draw.sqlite not exposed"
OUT=$(env $PROD APP_SECRET=short $PHP bin/check-deploy.php 2>&1); has "check-deploy flags a weak APP_SECRET" "$OUT" "FAIL.*APP_SECRET"
rm -f "$TMPDB"; exit $fail
