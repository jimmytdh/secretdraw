<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
require __DIR__ . '/../../includes/participants.php';
bootstrap();
admin_post();

$p = participant_get((int)($_GET['id'] ?? 0)) ?? not_found();
$eid = (int)$p['event_id'];
if ((event_get($eid)['status'] ?? '') === 'closed') {
    flash('danger', 'Links cannot be regenerated for a closed event.');
} else {
    $token = participant_regenerate_token((int)$p['id']);
    audit('token_regenerate', $eid, (int)$p['id']);
    $_SESSION['new_link'] = ['name' => $p['real_name'], 'url' => draw_url($token)];
}
redirect("/admin/events/$eid/participants");
