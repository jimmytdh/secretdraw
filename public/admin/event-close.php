<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
bootstrap();
admin_post();

$id = (int)($_GET['id'] ?? 0);
event_get($id) ?? not_found();
if (event_close($id)) {
    audit('event_close', $id);
    flash('success', 'Event closed. New reveals are disabled.');
} else {
    flash('danger', 'Only an open event can be closed.');
}
redirect("/admin/events/$id/participants");
