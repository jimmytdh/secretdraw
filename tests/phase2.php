<?php
// Usage: php tests/phase2.php — logic checks on a throwaway DB. HTTP behaviour is covered by tests/phase2-http.sh.
declare(strict_types=1);
$tmp = sys_get_temp_dir() . '/sd-test-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv("SECRET_DRAW_DB=$tmp");
require __DIR__ . '/../includes/auth.php';
bootstrap();
function check(string $n, bool $ok): void { echo ($ok ? 'PASS' : 'FAIL') . " $n\n"; if (!$ok) { $GLOBALS['failed'] = true; } }

db()->exec(file_get_contents(config('database')['schema']));
db()->prepare('INSERT INTO admin_users (username, password_hash) VALUES (?, ?)')->execute(['admin', password_hash('correct-horse-1', PASSWORD_DEFAULT)]);
$hash = db()->query('SELECT password_hash FROM admin_users')->fetchColumn();

check('password stored hashed', $hash !== 'correct-horse-1' && password_verify('correct-horse-1', $hash));
check('good credentials accepted', admin_authenticate('admin', 'correct-horse-1') === 1);
check('bad password rejected', admin_authenticate('admin', 'nope') === null);
check('unknown user rejected', admin_authenticate('ghost', 'correct-horse-1') === null);

$_SESSION = ['csrf' => 'abc'];
check('csrf accepts match', csrf_valid('abc'));
check('csrf rejects wrong/missing', !csrf_valid('abd') && !csrf_valid(null) && !csrf_valid(''));
$_SESSION = [];
check('csrf rejects when no session token', !csrf_valid('abc'));

for ($i = 0; $i < RATE_MAX - 1; $i++) { rate_fail('admin_login'); }
check('not limited below max', !rate_limited('admin_login'));
rate_fail('admin_login');
check('limited at max', rate_limited('admin_login'));
check('scopes are independent', !rate_limited('draw_token'));

@unlink($tmp);
exit(empty($GLOBALS['failed']) ? 0 : 1);
