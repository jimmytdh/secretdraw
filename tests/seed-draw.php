<?php
// Test helper: creates an event with 3 participants (distinct codenames/wishlists), finalizes it, sets the
// requested status (default open) and prints the three raw tokens, space-separated.
declare(strict_types=1);
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/events.php';
require __DIR__ . '/../includes/participants.php';
require __DIR__ . '/../includes/assignments.php';
bootstrap();
$eid = event_create(['name' => 'Draw Test', 'description' => '']);
$tokens = [];
foreach (['Alpha', 'Bravo', 'Charlie'] as $c) {
    [, $tokens[]] = participant_create($eid, ['real_name' => "Real $c", 'codename' => $c,
        'wishlist' => [1 => "$c-one", 2 => "$c-two", 3 => "$c-three"]]);
}
assignment_finalize($eid) === [] || exit(1);
$status = $argv[1] ?? 'open';
if ($status !== 'finalized') { event_open($eid); }
if ($status === 'closed') { event_close($eid); }
echo implode(' ', $tokens);
