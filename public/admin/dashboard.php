<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/reports.php';
bootstrap();
require_admin();

[$events, $totals] = dashboard_stats();

$title = 'Dashboard';
$navActive = 'dashboard';
require __DIR__ . '/../../includes/header.php';
?>
<section class="hero">
<?php if (!$events): ?>
  <p class="hero-line">Nothing to draw yet.</p>
  <p class="hero-sub">Create an event, add the people taking part, and generate assignments when everyone's wishlist is in.</p>
  <a class="btn btn-accent" href="/admin/events">Create your first event</a>
<?php elseif (!$totals['participants']): ?>
  <p class="hero-line">Your events are set up. Now add some people.</p>
<?php elseif ($totals['pending'] === 0): ?>
  <p class="hero-line">Everyone has revealed their recipient.</p>
  <div class="bar bar-lg" role="img" aria-label="All revealed"><i class="w-100"></i></div>
  <p class="hero-sub"><span data-stat="drawn"><?= $totals['drawn'] ?></span> of <span data-stat="participants"><?= $totals['participants'] ?></span> participants revealed, <span data-stat="pending">0</span> waiting.</p>
<?php else: ?>
  <p class="hero-line"><em data-stat="drawn"><?= $totals['drawn'] ?></em> of <span data-stat="participants"><?= $totals['participants'] ?></span> participants have revealed their recipient.</p>
  <div class="bar bar-lg" role="img" aria-label="<?= $totals['drawn'] ?> of <?= $totals['participants'] ?> revealed"><i class="<?= pct_class($totals['drawn'], $totals['participants']) ?>"></i></div>
  <p class="hero-sub"><span data-stat="pending"><?= $totals['pending'] ?></span> still waiting.</p>
<?php endif; ?>
</section>

<?php if ($events): ?>
<div class="stack">
  <section class="panel">
    <div class="panel-head"><h2>Events</h2><a class="btn btn-quiet btn-sm" href="/admin/events">Manage events</a></div>
    <?php render_event_rows($events); ?>
  </section>
  <?php $log = recent_audit(); if ($log): ?>
  <section class="panel">
    <div class="panel-head"><h2>Recent activity</h2></div>
    <ul class="log">
      <?php foreach ($log as $a): ?>
        <li><span><?= e(audit_label($a['action'])) ?><?= $a['event_name'] ? ' in ' . e($a['event_name']) : '' ?></span><time><?= e($a['created_at']) ?> UTC</time></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php';
