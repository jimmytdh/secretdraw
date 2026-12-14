<?php
// Usage: php tests/phase6.php — reporting logic on a throwaway DB.
declare(strict_types=1);
$tmp = sys_get_temp_dir() . '/sd-test-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv("SECRET_DRAW_DB=$tmp");
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/events.php';
require __DIR__ . '/../includes/participants.php';
require __DIR__ . '/../includes/assignments.php';
require __DIR__ . '/../includes/reports.php';
bootstrap();
function check(string $n, bool $ok): void { echo ($ok ? 'PASS' : 'FAIL') . " $n\n"; if (!$ok) { $GLOBALS['failed'] = true; } }
db()->exec(file_get_contents(config('database')['schema']));

$e1 = event_create(['name' => 'One', 'description' => '']);
$e2 = event_create(['name' => 'Two', 'description' => '']);
foreach (['Ana', 'Ben', 'Cy', 'Di'] as $n) {
    participant_create($e1, ['real_name' => "$n Real", 'codename' => strtoupper($n), 'wishlist' => [1 => "$n-1", 2 => "$n-2", 3 => "$n-3"]]);
}
participant_create($e2, ['real_name' => 'Solo', 'codename' => 'S', 'wishlist' => []]);
assignment_finalize($e1); event_open($e1);
$ids = db()->query("SELECT id FROM participants WHERE event_id=$e1 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
db()->exec("UPDATE participants SET drawn_at=CURRENT_TIMESTAMP WHERE id IN ({$ids[0]},{$ids[1]})");

[$rows, $t] = dashboard_stats();
check('totals: 5 participants, 2 drawn, 3 pending', $t === ['participants' => 5, 'drawn' => 2, 'pending' => 3]);
$byName = array_column($rows, null, 'event_name');
check('per-event counts match', $byName['One']['participants'] === 4 && $byName['One']['drawn'] === 2 && $byName['One']['pending'] === 2
    && $byName['Two']['participants'] === 1 && $byName['Two']['drawn'] === 0);

$rep = assignment_report($e1);
check('report has every participant once as giver', count($rep) === 4 && count(array_unique(array_column($rep, 'giver_codename'))) === 4);
check('report has every participant once as recipient', count(array_unique(array_column($rep, 'recipient_codename'))) === 4);
check('report: no self-assignment', count(array_filter($rep, fn($r) => $r['giver_codename'] === $r['recipient_codename'])) === 0);
check('report includes recipient wishlist of 3', count(array_filter($rep, fn($r) => count($r['recipient_wishlist']) === 3)) === 4);
check('report empty for draft event', assignment_report($e2) === []);

check('search by real name', count(participants_for_event($e1, 'ana')) === 1);
check('search by codename', count(participants_for_event($e1, 'CY')) === 1);
check('LIKE wildcards are literal', participants_for_event($e1, '%') === [] && participants_for_event($e1, '_') === []);
check('status drawn', count(participants_for_event($e1, '', 'drawn')) === 2);
check('status pending', count(participants_for_event($e1, '', 'pending')) === 2);
check('search + status combine', count(participants_for_event($e1, 'real', 'drawn')) === 2 && count(participants_for_event($e1, 'zzz', 'drawn')) === 0);
check('filter scoped to event', participants_for_event($e1, 'Solo') === []);

check('csv_safe neutralizes formulas', csv_safe('=1+1') === "'=1+1" && csv_safe('@x') === "'@x" && csv_safe('-5') === "'-5" && csv_safe('+1') === "'+1");
check('csv_safe leaves normal text', csv_safe('Ana Real') === 'Ana Real' && csv_safe('') === '');

check('link status: draft/finalized', link_status('draft', null) === 'Not open yet' && link_status('finalized', null) === 'Not open yet');
check('link status: open', link_status('open', null) === 'Ready' && link_status('open', 'x') === 'Used (viewable)');
check('link status: closed', link_status('closed', null) === 'Expired' && link_status('closed', 'x') === 'Used (viewable)');

@unlink($tmp);
exit(empty($GLOBALS['failed']) ? 0 : 1);
