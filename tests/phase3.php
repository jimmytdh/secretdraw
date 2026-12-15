<?php
// Usage: php tests/phase3.php — event/participant service checks on a throwaway DB.
declare(strict_types=1);
$tmp = sys_get_temp_dir() . '/sd-test-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv("SECRET_DRAW_DB=$tmp");
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/events.php';
require __DIR__ . '/../includes/participants.php';
bootstrap();
function check(string $n, bool $ok): void { echo ($ok ? 'PASS' : 'FAIL') . " $n\n"; if (!$ok) { $GLOBALS['failed'] = true; } }
db()->exec(file_get_contents(config('database')['schema']));

[, $err] = event_input(['event_name' => '  ']);
check('event name required', $err !== []);
[$ein, $err] = event_input(['event_name' => ' Office Draw ', 'description' => '']);
check('event input trimmed and valid', $err === [] && $ein['name'] === 'Office Draw');
$eid = event_create($ein);
check('new event is draft', event_get($eid)['status'] === 'draft');
event_update($eid, ['name' => 'Renamed', 'description' => 'd']);
check('draft event can be edited', event_get($eid)['event_name'] === 'Renamed');
db()->exec("UPDATE events SET status='finalized' WHERE id=$eid");
event_update($eid, ['name' => 'Hacked', 'description' => '']);
check('non-draft event not editable', event_get($eid)['event_name'] === 'Renamed');
check('finalized event cannot be closed', !event_close($eid));
db()->exec("UPDATE events SET status='open' WHERE id=$eid");
check('open event can be closed', event_close($eid) && event_get($eid)['status'] === 'closed');
db()->exec("UPDATE events SET status='draft' WHERE id=$eid");

$in = participant_input(['real_name' => ' Ana ', 'codename' => ' Panda ', 'wishlist' => [1 => 'Mug', 2 => '  ', 3 => 'Book']]);
check('wishlist blanks dropped, positions kept', $in['wishlist'] === [1 => 'Mug', 3 => 'Book'] && $in['real_name'] === 'Ana');
check('valid participant has no errors', participant_errors($eid, $in) === []);
check('missing names flagged', count(participant_errors($eid, participant_input([]))) === 2);
check('tampered wishlist (non-array) tolerated', participant_input(['wishlist' => 'x', 'real_name' => ['a']])['real_name'] === '');
check('overlong item flagged', participant_errors($eid, ['real_name' => 'a', 'codename' => 'b', 'wishlist' => [1 => str_repeat('x', 101)]]) !== []);

[$pid, $token] = participant_create($eid, $in);
$row = participant_get($pid);
check('token is 64 hex chars', (bool)preg_match('/^[0-9a-f]{64}$/', $token));
check('only SHA-256 hash stored', $row['token_hash'] === hash('sha256', $token) && $row['token_hash'] !== $token);
check('wishlist saved to positions 1 and 3', participants_for_event($eid)[0]['wishlist'] === [1 => 'Mug', 3 => 'Book']);
check('duplicate codename (case-insens.) flagged', participant_errors($eid, participant_input(['real_name' => 'Bo', 'codename' => 'PANDA'])) !== []);
check('duplicate real name flagged', participant_errors($eid, participant_input(['real_name' => 'ana', 'codename' => 'Z'])) !== []);
check('own record excluded from duplicate check on edit', participant_errors($eid, $in, $pid) === []);

participant_update($pid, participant_input(['real_name' => 'Ana', 'codename' => 'Panda', 'wishlist' => [2 => 'Pen']]));
check('update replaces wishlist', participants_for_event($eid)[0]['wishlist'] === [2 => 'Pen']);

participant_update($pid, participant_input(['real_name' => 'Ana', 'codename' => 'Panda', 'colors' => ' Blue ']));
check('colors saved trimmed', participants_for_event($eid)[0]['colors'] === 'Blue');
check('overlong colors flagged', participant_errors($eid, participant_input(['real_name' => 'q', 'codename' => 'q', 'wishlist' => [1 => 'a', 2 => 'b'], 'colors' => str_repeat('x', 101)])) === ['Color must be 100 characters or fewer.']);

$old = $row['token_hash'];
$new = participant_regenerate_token($pid);
check('regenerate replaces hash (old token dead)', participant_get($pid)['token_hash'] === hash('sha256', $new) && participant_get($pid)['token_hash'] !== $old);

[$p2] = participant_create($eid, participant_input(['real_name' => 'Ben', 'codename' => 'Fox']));
check('tokens unique per participant', participant_get($p2)['token_hash'] !== participant_get($pid)['token_hash']);

participant_delete($pid);
check('delete removes participant and cascades wishlist',
    participant_get($pid) === null && (int)db()->query("SELECT COUNT(*) FROM wishlists WHERE participant_id=$pid")->fetchColumn() === 0);

@unlink($tmp);
exit(empty($GLOBALS['failed']) ? 0 : 1);
