<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
bootstrap();
require_admin();

$id = (int)($_GET['id'] ?? 0);
$event = event_get($id) ?? not_found();
if ($event['status'] !== 'draft') {
    flash('danger', 'Only draft events can be edited.');
    redirect("/admin/events/$id/participants");
}

$errors = [];
$old = ['name' => $event['event_name'], 'description' => (string)$event['description']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_post();
    [$old, $errors] = event_input($_POST);
    if (!$errors) {
        event_update($id, $old);
        audit('event_edit', $id, null, $old['name']);
        flash('success', 'Event updated.');
        redirect("/admin/events/$id/participants");
    }
}

$title = 'Edit event';
$navActive = 'events';
require __DIR__ . '/../../includes/header.php';
?>
<a class="back" href="/admin/events/<?= $id ?>/participants">&lsaquo; Back to event</a>
<div class="page-head"><h1>Edit event</h1></div>
<form method="post" class="panel panel-pad narrow">
  <?= csrf_field() ?>
  <?php if ($errors): ?><div class="errors" role="alert"><?php foreach ($errors as $err): ?><p><?= e($err) ?></p><?php endforeach; ?></div><?php endif; ?>
  <label class="field"><span>Event name</span><input name="event_name" maxlength="100" required value="<?= e($old['name']) ?>"></label>
  <label class="field"><span>Description <small>(optional)</small></span><textarea name="description" maxlength="500"><?= e($old['description']) ?></textarea></label>
  <div class="actions"><button class="btn">Save changes</button><a class="btn btn-quiet" href="/admin/events/<?= $id ?>/participants">Cancel</a></div>
</form>
<?php require __DIR__ . '/../../includes/footer.php';
