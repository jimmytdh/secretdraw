<?php
// Usage: php tests/phase4.php — assignment engine checks on a throwaway DB.
declare(strict_types=1);
$tmp = sys_get_temp_dir() . '/sd-test-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv("SECRET_DRAW_DB=$tmp");
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/events.php';
require __DIR__ . '/../includes/participants.php';
require __DIR__ . '/../includes/assignments.php';
bootstrap();
ini_set('error_log', sys_get_temp_dir() . '/sd-test-errors.log'); // expected failures are logged; keep them out of the app log
function check(string $n, bool $ok): void { echo ($ok ? 'PASS' : 'FAIL') . " $n\n"; if (!$ok) { $GLOBALS['failed'] = true; } }
db()->exec(file_get_contents(config('database')['schema']));

/** Event with $n participants; $wishes items each. */
function make_event(int $n, int $wishes = 3): int
{
    $eid = event_create(['name' => "E$n", 'description' => '']);
    for ($i = 1; $i <= $n; $i++) {
        participant_create($eid, ['real_name' => "P$i", 'codename' => "C$i", 'wishlist' => $wishes ? array_combine(range(1, $wishes), array_map(fn($k) => "item$k", range(1, $wishes))) : []]);
    }
    return $eid;
}
function recips(int $eid): array { return db()->query("SELECT id, recipient_id FROM participants WHERE event_id=$eid ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR); }

// --- pure mapping ---
$ok = true; $variety = [];
foreach ([2, 3, 4, 5, 8, 20, 50] as $n) {
    $ids = range(101, 100 + $n);
    for ($t = 0; $t < 300; $t++) {
        $m = assignment_build($ids);
        $ok = $ok && assignment_map_valid($ids, $m);
        if ($n === 5) { $variety[json_encode($m)] = 1; }
    }
}
check('mapping valid (no self, bijection) for n=2,3,4,5,8,20,50 x300', $ok);
check('mapping is random (n=5 gives many distinct results)', count($variety) > 10);
check('n=2 is a swap', assignment_build([1, 2]) == [1 => 2, 2 => 1]);
try { assignment_build([1]); $threw = false; } catch (InvalidArgumentException) { $threw = true; }
check('fewer than 2 rejected', $threw);
check('validator rejects self-assignment', !assignment_map_valid([1, 2, 3], [1 => 1, 2 => 3, 3 => 2]));
check('validator rejects duplicate recipient', !assignment_map_valid([1, 2, 3], [1 => 2, 2 => 3, 3 => 3]));
check('validator rejects missing giver', !assignment_map_valid([1, 2, 3], [1 => 2, 2 => 3]));
check('validator rejects foreign id', !assignment_map_valid([1, 2, 3], [1 => 2, 2 => 3, 3 => 9]));

// --- finalize ---
$e1 = make_event(1);
check('one participant refused', assignment_finalize($e1) !== [] && event_get($e1)['status'] === 'draft');
$e0 = event_create(['name' => 'empty', 'description' => '']);
check('zero participants refused', assignment_finalize($e0) !== []);

$eShort = make_event(3, 2);
$err = assignment_finalize($eShort);
check('incomplete wishlist refused with names', $err !== [] && str_contains($err[0], 'P1'));
check('refused run leaves no assignments, still draft', array_filter(recips($eShort)) === [] && event_get($eShort)['status'] === 'draft');

foreach ([2, 3, 4, 5, 9] as $n) {
    $eid = make_event($n);
    $err = assignment_finalize($eid);
    $r = recips($eid);
    $valid = !$err && assignment_map_valid(array_keys($r), $r) && assignment_integrity_errors($eid) === [];
    check("finalize n=$n: valid assignment, status finalized", $valid && event_get($eid)['status'] === 'finalized' && event_get($eid)['finalized_at'] !== null);
}

$eid = make_event(4);
assignment_finalize($eid);
$before = recips($eid);
check('second finalize refused', assignment_finalize($eid) !== []);
check('repeat does not overwrite assignments', recips($eid) === $before);

// atomicity: make the final status update blow up and confirm nothing persisted
$eAtomic = make_event(4);
db()->exec("CREATE TRIGGER boom BEFORE UPDATE OF status ON events WHEN NEW.status='finalized' BEGIN SELECT RAISE(ABORT,'boom'); END");
$err = assignment_finalize($eAtomic);
db()->exec('DROP TRIGGER boom');
check('mid-transaction failure reported', $err !== []);
check('failure leaves no partial assignments and draft status', array_filter(recips($eAtomic)) === [] && event_get($eAtomic)['status'] === 'draft');
check('connection usable after rollback', assignment_finalize($eAtomic) === [] && event_get($eAtomic)['status'] === 'finalized');

// --- open ---
$eOpen = make_event(3);
check('cannot open a draft', event_open($eOpen) !== [] && event_get($eOpen)['status'] === 'draft');
assignment_finalize($eOpen);
db()->exec("UPDATE participants SET recipient_id = NULL WHERE id = (SELECT MIN(id) FROM participants WHERE event_id=$eOpen)");
check('open refused when integrity broken', event_open($eOpen) !== [] && event_get($eOpen)['status'] === 'finalized');
$eOk = make_event(3);
assignment_finalize($eOk);
check('finalized -> open succeeds', event_open($eOk) === [] && event_get($eOk)['status'] === 'open');
check('cannot open twice', event_open($eOk) !== []);

// integrity detectors
$eI = make_event(3);
assignment_finalize($eI);
[$a, $b, $c] = array_keys(recips($eI));
db()->exec("UPDATE participants SET recipient_id = NULL WHERE event_id=$eI");
db()->exec("UPDATE participants SET recipient_id = $b WHERE id = $a");
check('integrity: missing recipients detected', in_array('Every participant must have a recipient.', assignment_integrity_errors($eI), true));

@unlink($tmp);
exit(empty($GLOBALS['failed']) ? 0 : 1);
