<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
require __DIR__ . '/../../includes/participants.php';
bootstrap();
admin_post();

$p = participant_get((int)($_GET['id'] ?? 0)) ?? not_found();
$eid = (int)$p['event_id'];
if ((event_get($eid)['status'] ?? '') !== 'draft') {
    flash('danger', 'Participants can only be deleted while the event is a draft.');
} else {
    participant_delete((int)$p['id']);
    audit('participant_delete', $eid, (int)$p['id']);
    flash('success', 'Participant deleted.');
}
redirect("/admin/events/$eid/participants");
