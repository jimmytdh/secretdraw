<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
require __DIR__ . '/../../includes/participants.php';
require __DIR__ . '/../../includes/assignments.php';
bootstrap();
admin_post();

$id = (int)($_GET['id'] ?? 0);
event_get($id) ?? not_found();
$errors = event_open($id);
if ($errors) {
    flash('danger', implode(' ', $errors));
} else {
    audit('event_open', $id);
    flash('success', 'Event is open. Participants can now reveal their results.');
}
redirect("/admin/events/$id/participants");
