#!/usr/bin/env bash
# Usage: tests/run-all.sh — every automated check (takes ~2 minutes). Exit code 1 if anything fails.
PHP=${PHP:-/c/wamp64/bin/php/php8.2.8/php.exe}
cd "$(dirname "$0")/.."
rc=0
for t in tests/phase1.php tests/phase2.php tests/phase3.php tests/phase4.php tests/phase5.php tests/phase6.php tests/phase7.php tests/concurrency.php; do
  out=$($PHP $t 2>&1); r=$?; echo "$t: $(grep -c '^PASS' <<<"$out") passed, $(grep -c '^FAIL' <<<"$out") failed"; [ $r -ne 0 ] && { rc=1; grep '^FAIL' <<<"$out"; }
done
for t in tests/design-http.sh tests/phase2-http.sh tests/phase3-http.sh tests/phase4-http.sh tests/phase5-http.sh tests/phase6-http.sh tests/security-http.sh tests/e2e.sh; do
  out=$(bash $t 2>&1); r=$?; echo "$t: $(grep -c '^PASS' <<<"$out") passed, $(grep -c '^FAIL' <<<"$out") failed"; [ $r -ne 0 ] && { rc=1; grep '^FAIL' <<<"$out"; }
done
exit $rc
