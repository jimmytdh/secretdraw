<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
require __DIR__ . '/../../includes/participants.php';
require __DIR__ . '/../../includes/reports.php';
bootstrap();
require_admin();

$id = (int)($_GET['id'] ?? 0);
$event = event_get($id) ?? not_found();
$status = $event['status'];
$isDraft = $status === 'draft';

$errors = [];
$old = ['real_name' => '', 'codename' => '', 'wishlist' => [], 'colors' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_post();
    if (!$isDraft) {
        flash('danger', 'Participants can only be added while the event is a draft.');
        redirect("/admin/events/$id/participants");
    }
    $old = participant_input($_POST);
    $errors = participant_errors($id, $old);
    if (!$errors) {
        [$pid, $token] = participant_create($id, $old);
        audit('participant_add', $id, $pid); // never log the token
        $_SESSION['new_link'] = ['name' => $old['real_name'], 'url' => draw_url($token)]; // shown once
        redirect("/admin/events/$id/participants");
    }
}

$newLink = $_SESSION['new_link'] ?? null;
unset($_SESSION['new_link']);
$q = trim((string)($_GET['q'] ?? ''));
$statusFilter = in_array($_GET['status'] ?? '', ['drawn', 'pending'], true) ? $_GET['status'] : '';
$people = participants_for_event($id, $q, $statusFilter);
$totalPeople = (int)db()->query('SELECT COUNT(*) FROM participants WHERE event_id = ' . $id)->fetchColumn();
$revealed = (int)db()->query('SELECT COUNT(drawn_at) FROM participants WHERE event_id = ' . $id)->fetchColumn();
$filtered = $q !== '' || $statusFilter !== '';

$title = $event['event_name'];
$navActive = 'events';
require __DIR__ . '/../../includes/header.php';
?>
<a class="back" href="/admin/events">&lsaquo; All events</a>
<div class="page-head">
  <div>
    <h1><?= e($event['event_name']) ?> <?= pill($status) ?></h1>
    <?php if ($event['description']): ?><p class="muted"><?= e($event['description']) ?></p><?php endif; ?>
  </div>
  <div class="actions">
    <?php if ($isDraft): ?><a class="btn btn-quiet btn-sm" href="/admin/events/<?= $id ?>/edit">Edit event</a><?php endif; ?>
    <?php if (!$isDraft): ?><a class="btn btn-quiet btn-sm" href="/admin/events/<?= $id ?>/assignments">View assignments</a><?php endif; ?>
    <a class="btn btn-quiet btn-sm" href="/admin/events/<?= $id ?>/export.csv?type=participants">Export participants</a>
    <?php if (!$isDraft): ?><a class="btn btn-quiet btn-sm" href="/admin/events/<?= $id ?>/export.csv?type=assignments">Export assignments</a><?php endif; ?>
  </div>
</div>

<div class="grid-2 side">
  <section class="panel">
    <div class="panel-head"><h2>Participants <span class="muted"><?= count($people) ?><?= count($people) !== $totalPeople ? ' of ' . $totalPeople : '' ?></span></h2></div>
    <form method="get" class="filter" role="search">
      <input name="q" data-live-filter value="<?= e($q) ?>" placeholder="Search by name or codename" aria-label="Search participants">
      <select name="status" aria-label="Reveal status">
        <option value="">Everyone</option>
        <option value="drawn"<?= $statusFilter === 'drawn' ? ' selected' : '' ?>>Revealed</option>
        <option value="pending"<?= $statusFilter === 'pending' ? ' selected' : '' ?>>Waiting</option>
      </select>
      <button class="btn btn-quiet btn-sm">Filter</button>
      <?php if ($filtered): ?><a class="btn btn-quiet btn-sm" href="/admin/events/<?= $id ?>/participants">Clear</a><?php endif; ?>
    </form>
    <?php if (!$people): ?>
      <div class="empty">
        <h2><?= $totalPeople ? 'No participants match' : 'No participants yet' ?></h2>
        <p><?= $totalPeople ? 'Try a different name or clear the filter.' : 'Add people with the form. Each one gets a private link.' ?></p>
      </div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Person</th><th>Wishlist</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($people as $p): $pid = (int)$p['id']; ?>
        <tr data-q="<?= e(mb_strtolower($p['real_name'] . ' ' . $p['codename'])) ?>">
          <td class="who"><strong><?= e($p['real_name']) ?></strong><span>Codename: <?= e($p['codename']) ?></span>
            <?php if ($p['manito']): ?><span class="manito">Manito/Manita: <b><?= e($p['manito']) ?></b></span><?php endif; ?>
            <div class="btn-row">
              <?php if ($isDraft): ?>
                <button class="btn btn-quiet btn-sm" data-dialog-open="edit<?= $pid ?>">Edit</button>
                <form method="post" action="/admin/participants/<?= $pid ?>/delete" data-confirm="<?= e($p['real_name']) ?> and their wishlist will be removed from this event." data-confirm-title="Delete participant?" data-confirm-ok="Delete" data-confirm-danger>
                  <?= csrf_field() ?><button class="btn btn-danger btn-sm">Delete</button></form>
              <?php endif; ?>
              <?php if ($status !== 'closed'): ?>
                <form method="post" action="/admin/participants/<?= $pid ?>/regenerate-token" data-confirm="The old link will stop working straight away. You'll get a new one to send to <?= e($p['real_name']) ?>." data-confirm-title="Make a new link?" data-confirm-ok="Make new link">
                  <?= csrf_field() ?><button class="btn btn-quiet btn-sm">New link</button></form>
              <?php endif; ?>
              <?php if (($p['colors'] ?? '') !== ''): ?><span class="pill">Color: <?= e($p['colors']) ?></span><?php endif; ?>
            </div>
            <?php if ($isDraft): ?>
            <dialog class="dialog" id="edit<?= $pid ?>" aria-labelledby="edit<?= $pid ?>-t">
              <form method="post" action="/admin/participants/<?= $pid ?>/update">
                <?= csrf_field() ?>
                <div class="dialog-body">
                  <h2 id="edit<?= $pid ?>-t">Edit participant</h2>
                  <div class="row-2">
                    <label class="field"><span>Real name</span><input name="real_name" maxlength="100" required value="<?= e($p['real_name']) ?>"></label>
                    <label class="field"><span>Codename</span><input name="codename" maxlength="50" required value="<?= e($p['codename']) ?>"></label>
                  </div>
                  <?php foreach ([1, 2, 3] as $n): ?>
                    <label class="field"><span>Wishlist item <?= $n ?></span><input name="wishlist[<?= $n ?>]" maxlength="100"<?= $n <= 2 ? ' required' : '' ?> value="<?= e($p['wishlist'][$n] ?? '') ?>"></label>
                  <?php endforeach; ?>
                  <label class="field"><span>Color</span><input name="colors" maxlength="100" value="<?= e($p['colors']) ?>"></label>
                </div>
                <div class="dialog-foot">
                  <button type="button" class="btn btn-quiet" data-dialog-close>Cancel</button>
                  <button class="btn">Save changes</button>
                </div>
              </form>
            </dialog>
            <?php endif; ?>
          </td>
          <td data-label="Wishlist">
            <?php if ($p['wishlist']): ?><ul class="wish"><?php foreach ($p['wishlist'] as $n => $item): ?><li><b><?= (int)$n ?></b><?= e($item) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if (!isset($p['wishlist'][1], $p['wishlist'][2])): ?><span class="gap-note">Needs items 1 and 2</span><?php endif; ?>
          </td>
          <td data-label="Status"><?= $p['drawn_at'] ? pill('drawn', 'Revealed') : pill('pending', 'Waiting') ?><div class="muted small"><?= e(link_status($status, $p['drawn_at'])) ?></div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <aside class="stack sticky">
  <?php if ($isDraft): ?>
    <form method="post" class="panel panel-pad">
      <h2>Add a participant</h2>
      <p class="muted small">Each person gets a private link. Wishlist items 1 and 2 are required; item 3 is optional.</p>
      <?php if ($errors): ?><div class="errors" role="alert"><?php foreach ($errors as $err): ?><p><?= e($err) ?></p><?php endforeach; ?></div><?php endif; ?>
      <?= csrf_field() ?>
      <label class="field"><span>Real name</span><input name="real_name" maxlength="100" required value="<?= e($old['real_name']) ?>"></label>
      <label class="field"><span>Codename</span><input name="codename" maxlength="50" required value="<?= e($old['codename']) ?>"></label>
      <?php foreach ([1, 2, 3] as $n): ?>
        <label class="field"><span>Wishlist item <?= $n ?></span><input name="wishlist[<?= $n ?>]" maxlength="100"<?= $n <= 2 ? ' required' : '' ?> value="<?= e($old['wishlist'][$n] ?? '') ?>"></label>
      <?php endforeach; ?>
      <label class="field"><span>Color</span><input name="colors" maxlength="100" value="<?= e($old['colors']) ?>"></label>
      <button class="btn btn-block">Add participant</button>
    </form>
    <?php if ($totalPeople >= 2): ?>
    <form method="post" action="/admin/events/<?= $id ?>/generate-assignments" class="panel panel-pad"
          data-confirm="Everyone is matched at random and the list of participants is locked. This can't be undone." data-confirm-title="Generate assignments?" data-confirm-ok="Generate">
      <h2>Ready to draw?</h2>
      <p class="muted small">Matches everyone with one recipient, nobody with themselves.</p>
      <?= csrf_field() ?><button class="btn btn-accent btn-block">Generate assignments</button>
    </form>
    <?php endif; ?>
  <?php elseif ($status === 'finalized'): ?>
    <form method="post" action="/admin/events/<?= $id ?>/open" class="panel panel-pad"
          data-confirm="Participants will be able to open their links and reveal their recipient." data-confirm-title="Open the event?" data-confirm-ok="Open event">
      <h2>Assignments are locked</h2>
      <p class="muted small">Send each person their private link, then open the event so they can reveal.</p>
      <?= csrf_field() ?><button class="btn btn-accent btn-block">Open event</button>
    </form>
  <?php elseif ($status === 'open'): ?>
    <section class="panel panel-pad">
      <h2>Revealing now</h2>
      <p class="muted small"><?= $revealed ?> of <?= $totalPeople ?> have revealed their recipient.</p>
      <div class="bar bar-lg" role="img" aria-label="<?= $revealed ?> of <?= $totalPeople ?> revealed"><i class="<?= pct_class($revealed, $totalPeople) ?>"></i></div>
      <form method="post" action="/admin/events/<?= $id ?>/close" data-confirm="People who haven't revealed yet won't be able to. Those who have can still see their recipient." data-confirm-title="Close this event?" data-confirm-ok="Close event" data-confirm-danger>
        <?= csrf_field() ?><button class="btn btn-danger btn-block">Close event</button></form>
    </section>
  <?php else: ?>
    <section class="panel panel-pad">
      <h2>Event closed</h2>
      <p class="muted small">New reveals are off. <?= $revealed ?> of <?= $totalPeople ?> revealed; they can still open their link to see their recipient.</p>
    </section>
  <?php endif; ?>
  </aside>
</div>

<?php if ($newLink): ?>
<dialog class="dialog" id="link-dialog" aria-labelledby="link-title" open data-autoopen>
  <div class="dialog-body">
    <h2 id="link-title">Personal link for <?= e($newLink['name']) ?></h2>
    <p>Copy it now and send it privately. For safety it isn't stored, so it can't be shown again. If it gets lost, make a new link.</p>
    <div class="copybox">
      <input id="newlink" readonly value="<?= e($newLink['url']) ?>" aria-label="Personal link">
      <button type="button" class="btn" data-copy="#newlink">Copy link</button>
    </div>
  </div>
  <div class="dialog-foot"><button type="button" class="btn btn-quiet" data-dialog-close>Done</button></div>
</dialog>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php';
