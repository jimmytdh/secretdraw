<?php
// Usage: php tests/concurrency.php — real multi-process races on one SQLite file (reveal and finalize).
declare(strict_types=1);
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/events.php';
require __DIR__ . '/../includes/participants.php';
require __DIR__ . '/../includes/assignments.php';
require __DIR__ . '/../includes/draw.php';

if (($argv[1] ?? '') === 'worker') { // worker <mode> <id> <startAt>
    bootstrap();
    ini_set('error_log', sys_get_temp_dir() . '/sd-conc-worker.log');
    while (microtime(true) < (float)$argv[4]) { /* spin so all workers fire together */ }
    if ($argv[2] === 'reveal') { draw_reveal((int)$argv[3]); echo 'done'; }
    else { echo assignment_finalize((int)$argv[3]) === [] ? 'won' : 'lost'; }
    exit(0);
}

$db = sys_get_temp_dir() . '/sd-conc-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv("SECRET_DRAW_DB=$db");
bootstrap();
ini_set('error_log', sys_get_temp_dir() . '/sd-conc-parent.log');
function check(string $n, bool $ok): void { echo ($ok ? 'PASS' : 'FAIL') . " $n\n"; if (!$ok) { $GLOBALS['failed'] = true; } }
db()->exec(file_get_contents(config('database')['schema']));

function make(int $n): int
{
    $e = event_create(['name' => 'Race', 'description' => '']);
    for ($i = 1; $i <= $n; $i++) {
        participant_create($e, ['real_name' => "R$i", 'codename' => "C$i", 'wishlist' => [1 => 'a', 2 => 'b', 3 => 'c']]);
    }
    return $e;
}
/** Starts $n workers at the same instant and returns their outputs. */
function race(string $mode, int $id, int $n): array
{
    $start = microtime(true) + 1.5;
    $procs = [];
    for ($i = 0; $i < $n; $i++) {
        $procs[] = proc_open([PHP_BINARY, __FILE__, 'worker', $mode, (string)$id, (string)$start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $procs[$i] = [$procs[$i], $pipes];
    }
    $out = [];
    foreach ($procs as [$p, $pipes]) {
        $out[] = trim(stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]));
        proc_close($p);
    }
    return $out;
}

// --- 12 simultaneous reveals of the same participant ---
$e = make(4);
assignment_finalize($e);
event_open($e);
$pid = (int)db()->query("SELECT MIN(id) FROM participants WHERE event_id=$e")->fetchColumn();
db()->exec('CREATE TABLE reveal_log (n INTEGER)');
db()->exec('CREATE TRIGGER t_reveal AFTER UPDATE OF drawn_at ON participants BEGIN INSERT INTO reveal_log VALUES (1); END');
$before = db()->query("SELECT group_concat(recipient_id) FROM participants WHERE event_id=$e")->fetchColumn();
$res = race('reveal', $pid, 12);
check('all 12 reveal workers finished cleanly', $res === array_fill(0, 12, 'done'));
check('drawn_at written exactly once', (int)db()->query('SELECT COUNT(*) FROM reveal_log')->fetchColumn() === 1);
check('participant is marked drawn', db()->query("SELECT drawn_at IS NOT NULL FROM participants WHERE id=$pid")->fetchColumn() === 1);
check('assignments unchanged by the race', db()->query("SELECT group_concat(recipient_id) FROM participants WHERE event_id=$e")->fetchColumn() === $before);
db()->exec('DROP TRIGGER t_reveal');

// --- 8 simultaneous "Generate assignments" on one draft event ---
$e2 = make(6);
$res = race('finalize', $e2, 8);
check('exactly one finalize wins', count(array_keys($res, 'won')) === 1 && count(array_keys($res, 'lost')) === 7);
$r = db()->query("SELECT id, recipient_id FROM participants WHERE event_id=$e2")->fetchAll(PDO::FETCH_KEY_PAIR);
check('result is one valid assignment (no self, bijection)', assignment_map_valid(array_keys($r), $r) && assignment_integrity_errors($e2) === []);
check('event finalized once', event_get($e2)['status'] === 'finalized' && event_get($e2)['finalized_at'] !== null);

@unlink($db);
exit(empty($GLOBALS['failed']) ? 0 : 1);
