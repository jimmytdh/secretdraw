<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
require __DIR__ . '/../../includes/participants.php';
require __DIR__ . '/../../includes/assignments.php';
require __DIR__ . '/../../includes/backup.php';
bootstrap();
admin_post();

$id = (int)($_GET['id'] ?? 0);
event_get($id) ?? not_found();
backup_before('finalize'); // safety copy; a failure is logged but doesn't block the admin
$errors = assignment_finalize($id);
if ($errors) {
    flash('danger', implode(' ', $errors));
} else {
    audit('assignments_generated', $id);
    flash('success', 'Assignments generated and locked. Distribute the personal links, then open the event.');
}
redirect("/admin/events/$id/participants");
