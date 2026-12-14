<?php
// Usage: php tests/phase7.php — backup/restore (via the real CLI scripts), HTTPS detection, state transitions.
declare(strict_types=1);
$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/sd-p7-' . bin2hex(random_bytes(4));
mkdir($dir);
function check(string $n, bool $ok): void { echo ($ok ? 'PASS' : 'FAIL') . " $n\n"; if (!$ok) { $GLOBALS['failed'] = true; } }

/** Runs php with args against a given database file, in a child process. @return array{0:int,1:string} */
function cli(array $args, string $db): array
{
    $p = proc_open([PHP_BINARY, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__),
        array_merge(getenv(), ['SECRET_DRAW_DB' => $db]));
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    return [proc_close($p), trim($out)];
}
function sqlc(string $db, string $sql): string
{
    [, $o] = cli(['-r', 'require "includes/helpers.php"; $s = db()->query($argv[1]); echo $s ? $s->fetchColumn() : "";', $sql], $db);
    return $o;
}

// ---- backup / restore through the real scripts ----
$live = "$dir/live.sqlite";
cli(['bin/init-db.php'], $live);
sqlc($live, "INSERT INTO events (event_name) VALUES ('Before')");
[$code, $out] = cli(['bin/backup.php', '3'], $live);
$b1 = trim(str_replace('Backup written:', '', $out));
check('backup script succeeds and writes a file', $code === 0 && is_file($b1) && dirname($b1) === "$dir/backups");

sqlc($live, "INSERT INTO events (event_name) VALUES ('After')");
check('live DB changed after backup', sqlc($live, 'SELECT COUNT(*) FROM events') === '2');

[$code] = cli(['bin/restore.php', $b1], $live);
check('restore refuses without --yes', $code === 1 && sqlc($live, 'SELECT COUNT(*) FROM events') === '2');

file_put_contents("$dir/garbage.sqlite", 'this is not a database');
[$code] = cli(['bin/restore.php', "$dir/garbage.sqlite", '--yes'], $live);
check('restore rejects a non-database file, live DB untouched', $code === 1 && sqlc($live, 'SELECT COUNT(*) FROM events') === '2');

$bad = new PDO("sqlite:$dir/empty.sqlite"); $bad->exec('CREATE TABLE x(a)'); $bad = null;
[$code, $msg] = cli(['bin/restore.php', "$dir/empty.sqlite", '--yes'], $live);
check('restore rejects a SQLite file without our tables', $code === 1 && str_contains($msg, 'Missing table') && sqlc($live, 'SELECT COUNT(*) FROM events') === '2');

$bytes = file_get_contents($b1);
file_put_contents("$dir/corrupt.sqlite", substr($bytes, 0, 4096) . str_repeat("\xFF", max(0, strlen($bytes) - 4096)));
[$code] = cli(['bin/restore.php', "$dir/corrupt.sqlite", '--yes'], $live);
check('restore rejects a corrupted database', $code === 1 && sqlc($live, 'SELECT COUNT(*) FROM events') === '2');

[$code] = cli(['bin/restore.php', $b1, '--yes'], $live);
check('restore of a good backup succeeds', $code === 0);
check('restored data matches the backup (1 event "Before")', sqlc($live, 'SELECT COUNT(*) FROM events') === '1' && sqlc($live, 'SELECT event_name FROM events') === 'Before');
check('restore left a pre-restore safety copy', count(glob("$dir/backups/pre-restore-*.sqlite")) === 1);
check('restored DB passes integrity + FK checks', sqlc($live, 'PRAGMA integrity_check') === 'ok' && sqlc($live, 'PRAGMA foreign_key_check') === '');
check('foreign keys still enforced after restore', str_contains(cli(['-r', 'require "includes/helpers.php"; try { db()->exec("INSERT INTO participants (event_id,real_name,codename) VALUES (99,\"a\",\"b\")"); echo "allowed"; } catch (PDOException) { echo "blocked"; }'], $live)[1], 'blocked'));

for ($i = 0; $i < 5; $i++) { cli(['bin/backup.php', '3'], $live); usleep(150000); }
check('retention keeps only the newest 3 scheduled backups', count(glob("$dir/backups/secret-draw-*.sqlite")) === 3);

// ---- HTTPS detection ----
putenv('SECRET_DRAW_DB=' . "$dir/app.sqlite");
require "$root/includes/auth.php";
require "$root/includes/events.php";
require "$root/includes/participants.php";
require "$root/includes/assignments.php";
require "$root/includes/draw.php";
bootstrap();
ini_set('error_log', "$dir/err.log");
db()->exec(file_get_contents(config('database')['schema']));
$_SERVER = ['HTTPS' => 'on'];                        check('https detected via HTTPS=on', is_https());
$_SERVER = ['HTTPS' => 'off'];                       check('HTTPS=off is not https', !is_https());
$_SERVER = ['HTTP_X_FORWARDED_PROTO' => 'https'];    check('X-Forwarded-Proto ignored unless TRUST_PROXY=1', !is_https());
$_SERVER = ['HTTP_HOST' => 'evil.test'];             check('base_url falls back to Host only when APP_URL unset', base_url() === 'http://evil.test');

// ---- state transition matrix: which operations work in which status ----
function event_in(string $status): int
{
    $eid = event_create(['name' => "S-$status", 'description' => '']);
    foreach (['A', 'B', 'C'] as $c) {
        participant_create($eid, ['real_name' => "R$c", 'codename' => $c, 'wishlist' => [1 => 'a', 2 => 'b', 3 => 'c']]);
    }
    if ($status !== 'draft') { assignment_finalize($eid); }
    if ($status === 'open' || $status === 'closed') { event_open($eid); }
    if ($status === 'closed') { event_close($eid); }
    return $eid;
}
$ops = [
    'edit'     => fn($e) => (event_update($e, ['name' => 'X', 'description' => '']) ?? null) || event_get($e)['event_name'] === 'X',
    'generate' => fn($e) => assignment_finalize($e) === [],
    'open'     => fn($e) => event_open($e) === [],
    'close'    => fn($e) => event_close($e),
];
$expect = [ // operation => the only status where it should work
    'edit' => 'draft', 'generate' => 'draft', 'open' => 'finalized', 'close' => 'open',
];
foreach ($ops as $name => $fn) {
    $allowed = [];
    foreach (['draft', 'finalized', 'open', 'closed'] as $status) {
        $e = event_in($status);
        $before = db()->query("SELECT group_concat(recipient_id) FROM participants WHERE event_id=$e")->fetchColumn();
        if ($fn($e)) { $allowed[] = $status; }
        if ($status !== 'draft') { // existing assignments must never change
            check("$name in $status leaves assignments untouched", db()->query("SELECT group_concat(recipient_id) FROM participants WHERE event_id=$e")->fetchColumn() === $before);
        }
    }
    check("$name allowed only from {$expect[$name]}", $allowed === [$expect[$name]]);
}
foreach (['draft', 'finalized', 'open', 'closed'] as $status) {
    $e = event_in($status);
    $pid = (int)db()->query("SELECT MIN(id) FROM participants WHERE event_id=$e")->fetchColumn();
    draw_reveal($pid);
    $drawn = db()->query("SELECT drawn_at IS NOT NULL FROM participants WHERE id=$pid")->fetchColumn() === 1;
    check("reveal " . ($status === 'open' ? 'works' : 'is blocked') . " when $status", $drawn === ($status === 'open'));
}

exit(empty($GLOBALS['failed']) ? 0 : 1);
