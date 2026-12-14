<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
require __DIR__ . '/../../includes/reports.php';
bootstrap();
require_admin();

$errors = [];
$old = ['name' => '', 'description' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_post();
    [$old, $errors] = event_input($_POST);
    if (!$errors) {
        $id = event_create($old);
        audit('event_create', $id, null, $old['name']);
        flash('success', 'Event created. Add the people taking part.');
        redirect("/admin/events/$id/participants");
    }
}
[$events] = dashboard_stats();

$title = 'Events';
$navActive = 'events';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
  <div><h1>Events</h1><p class="muted">Each event has its own people, wishlists and assignments.</p></div>
  <div class="actions"><button class="btn btn-accent" data-dialog-open="new-event">New event</button></div>
</div>

<?php if (!$events): ?>
  <section class="panel empty">
    <?= seal_svg() ?>
    <h2>No events yet</h2>
    <p>Create one to start adding participants and their wishlists.</p>
    <button class="btn btn-accent" data-dialog-open="new-event">Create an event</button>
  </section>
<?php else: ?>
  <section class="panel"><?php render_event_rows($events); ?></section>
<?php endif; ?>

<dialog class="dialog" id="new-event" aria-labelledby="new-event-title"<?= $errors ? ' open data-autoopen' : '' ?>>
  <form method="post" action="/admin/events">
    <?= csrf_field() ?>
    <div class="dialog-body">
      <h2 id="new-event-title">New event</h2>
      <p>Give it a name your group will recognise.</p>
      <?php if ($errors): ?><div class="errors" role="alert"><?php foreach ($errors as $err): ?><p><?= e($err) ?></p><?php endforeach; ?></div><?php endif; ?>
      <label class="field"><span>Event name</span><input name="event_name" maxlength="100" required value="<?= e($old['name']) ?>"></label>
      <label class="field"><span>Description <small>(optional)</small></span><textarea name="description" maxlength="500"><?= e($old['description']) ?></textarea></label>
    </div>
    <div class="dialog-foot">
      <button type="button" class="btn btn-quiet" data-dialog-close>Cancel</button>
      <button class="btn">Create event</button>
    </div>
  </form>
</dialog>
<?php require __DIR__ . '/../../includes/footer.php';
