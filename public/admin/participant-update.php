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
    flash('danger', 'Participants can only be changed while the event is a draft.');
    redirect("/admin/events/$eid/participants");
}
$in = participant_input($_POST);
$errors = participant_errors($eid, $in, (int)$p['id']);
if ($errors) {
    flash('danger', implode(' ', $errors));
} else {
    participant_update((int)$p['id'], $in);
    audit('participant_update', $eid, (int)$p['id']);
    flash('success', 'Participant updated.');
}
redirect("/admin/events/$eid/participants");
