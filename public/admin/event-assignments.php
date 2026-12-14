<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
require __DIR__ . '/../../includes/participants.php';
require __DIR__ . '/../../includes/reports.php';
bootstrap();
require_admin();
header('Cache-Control: no-store');

$id = (int)($_GET['id'] ?? 0);
$event = event_get($id) ?? not_found();
if ($event['status'] === 'draft') {
    flash('danger', 'Assignments have not been generated yet.');
    redirect("/admin/events/$id/participants");
}
$rows = assignment_report($id);

$title = 'Assignments - ' . $event['event_name'];
$navActive = 'events';
require __DIR__ . '/../../includes/header.php';
?>
<a class="back" href="/admin/events/<?= $id ?>/participants">&lsaquo; <?= e($event['event_name']) ?></a>
<div class="page-head">
  <div><h1>Assignments</h1><p class="muted">Who gives to whom. Keep this to yourself: participants should only learn their own recipient.</p></div>
  <div class="actions"><a class="btn btn-quiet btn-sm" href="/admin/events/<?= $id ?>/export.csv?type=assignments">Export CSV</a></div>
</div>
<section class="panel"><div class="tbl-wrap"><table class="tbl">
  <thead><tr><th>Giver</th><th><span class="sr-only">gives to</span></th><th>Recipient</th><th>Recipient's wishlist</th><th>Revealed</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="who"><strong><?= e($r['giver_real_name']) ?></strong><span><?= e($r['giver_codename']) ?></span></td>
      <td class="arrow" aria-hidden="true">&rarr;</td>
      <td class="who"><strong><?= e($r['recipient_real_name']) ?></strong><span><?= e($r['recipient_codename']) ?></span></td>
      <td><ul class="wish"><?php foreach ($r['recipient_wishlist'] as $n => $item): ?><li><b><?= (int)$n ?></b><?= e($item) ?></li><?php endforeach; ?></ul></td>
      <td><?= $r['drawn_at'] ? '<span class="small">' . e($r['drawn_at']) . ' UTC</span>' : pill('pending', 'Waiting') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php require __DIR__ . '/../../includes/footer.php';
