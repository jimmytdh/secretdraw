<?php
// Usage: php tests/phase5.php — draw/reveal logic on a throwaway DB.
declare(strict_types=1);
$tmp = sys_get_temp_dir() . '/sd-test-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv("SECRET_DRAW_DB=$tmp");
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/events.php';
require __DIR__ . '/../includes/participants.php';
require __DIR__ . '/../includes/draw.php';
bootstrap();
ini_set('error_log', sys_get_temp_dir() . '/sd-test-errors.log');
function check(string $n, bool $ok): void { echo ($ok ? 'PASS' : 'FAIL') . " $n\n"; if (!$ok) { $GLOBALS['failed'] = true; } }
db()->exec(file_get_contents(config('database')['schema']));

function seed(string $status): array
{
    $eid = event_create(['name' => "E$status", 'description' => '']);
    $t = [];
    foreach (['A', 'B', 'C'] as $c) {
        [$id, $t[$c]] = participant_create($eid, ['real_name' => "Real$c", 'codename' => $c, 'wishlist' => [1 => "$c-1", 2 => "$c-2", 3 => "$c-3"], 'colors' => "$c-color"]);
    }
    assignment_finalize($eid);
    if ($status !== 'finalized') { event_open($eid); }
    if ($status === 'closed') { event_close($eid); }
    return [$eid, $t];
}

[$eid, $t] = seed('open');
$a = draw_lookup($t['A']);
check('valid token found, joins event status', $a && $a['codename'] === 'A' && $a['event_status'] === 'open');
check('unknown token -> null', draw_lookup(str_repeat('a', 64)) === null);
check('malformed token -> null', draw_lookup('../../etc/passwd') === null && draw_lookup('') === null);
check('hash of token stored, not token', draw_lookup(hash('sha256', $t['A'])) === null);

check('not drawn initially', $a['drawn_at'] === null);
draw_reveal((int)$a['id']);
$drawn = db()->query("SELECT drawn_at FROM participants WHERE id={$a['id']}")->fetchColumn();
check('first reveal sets drawn_at', $drawn !== null);
$rec1 = db()->query("SELECT recipient_id FROM participants WHERE id={$a['id']}")->fetchColumn();
db()->exec("UPDATE participants SET drawn_at = '2000-01-01 00:00:00' WHERE id={$a['id']}");
draw_reveal((int)$a['id']);
check('second reveal does not touch drawn_at', db()->query("SELECT drawn_at FROM participants WHERE id={$a['id']}")->fetchColumn() === '2000-01-01 00:00:00');
check('assignment unchanged by reveals', db()->query("SELECT recipient_id FROM participants WHERE id={$a['id']}")->fetchColumn() === $rec1);

$res = draw_result((int)$a['id']);
$recCode = db()->query("SELECT codename FROM participants WHERE id=$rec1")->fetchColumn();
check('result is the assigned recipient with their own wishlist', $res['codename'] === $recCode && count($res['wishlist']) === 3 && str_starts_with($res['wishlist'][2], $recCode));
check('result has the recipient\'s colors', $res['colors'] === "$recCode-color");
check('result exposes only codename, colors + wishlist', array_keys($res) === ['codename', 'colors', 'wishlist']);

[, $f] = seed('finalized');
draw_reveal((int)draw_lookup($f['A'])['id']);
check('no reveal while finalized', draw_lookup($f['A'])['drawn_at'] === null);
[, $c] = seed('closed');
draw_reveal((int)draw_lookup($c['A'])['id']);
check('no reveal when closed', draw_lookup($c['A'])['drawn_at'] === null);

// drawn participant keeps access after close
[$eid2, $o] = seed('open');
draw_reveal((int)draw_lookup($o['B'])['id']);
event_close($eid2);
$b = draw_lookup($o['B']);
check('drawn participant still has result after close', $b['event_status'] === 'closed' && $b['drawn_at'] !== null && draw_result((int)$b['id']) !== null);

// integrity: missing recipient -> no reveal
[, $m] = seed('open');
$mid = (int)draw_lookup($m['C'])['id'];
db()->exec("UPDATE participants SET recipient_id = NULL WHERE id = $mid");
draw_reveal($mid);
check('missing assignment: no reveal', db()->query("SELECT drawn_at FROM participants WHERE id=$mid")->fetchColumn() === null);
check('missing assignment: no result', draw_result($mid) === null);

// rate limit: 4 failures so far; reach the limit
for ($i = 0; $i < RATE_MAX; $i++) { draw_lookup(str_repeat('b', 64)); if (rate_limited('draw_token')) { break; } }
check('invalid attempts eventually rate limited', rate_limited('draw_token'));

@unlink($tmp);
exit(empty($GLOBALS['failed']) ? 0 : 1);
