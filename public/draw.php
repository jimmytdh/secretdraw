<?php
declare(strict_types=1);
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/draw.php';
bootstrap();
draw_headers();

$token = (string)($_GET['token'] ?? '');
$p = draw_lookup($token);

// What to show: invalid | not_open | ready | result | closed | error
$view = 'invalid';
$result = null;
if ($p) {
    if ($p['drawn_at'] !== null) {
        $result = draw_result((int)$p['id']);
        $view = $result ? 'result' : 'error';
    } else {
        $view = match ($p['event_status']) {
            'open' => 'ready',
            'closed' => 'closed',
            default => 'not_open', // draft, finalized
        };
    }
    if ($view === 'ready') {
        session_boot('sd_draw', '/draw'); // only needed for the reveal form's CSRF token
    }
}
if ($view === 'invalid') {
    http_response_code(404);
} elseif ($view === 'error') {
    http_response_code(500);
}
$justRevealed = $view === 'result' && ($_GET['r'] ?? '') === '1'; // plays the unveiling animation once

$title = $p ? $p['event_name'] : 'Secret Draw';
$page = 'draw';
require __DIR__ . '/../includes/header.php';
?>
<div class="scene">
<?php if ($view === 'invalid' || $view === 'error'): ?>
  <?= seal_svg('seal-big') ?>
  <div class="notice">
    <?php if ($view === 'invalid'): ?>
      <strong>Link not valid</strong>
      This link is invalid or no longer active. Ask the organizer for your personal link.
    <?php else: ?>
      <strong>Something went wrong</strong>
      Please contact the organizer.
    <?php endif; ?>
  </div>
<?php else: ?>
  <h1 class="sr-only">Hello, <?= e($p['codename']) ?>!</h1>
  <div class="swing">
    <div class="string"></div>
    <div class="tag<?= $view === 'result' ? ($justRevealed ? ' flip-in' : ' is-flipped') : '' ?>"<?= $justRevealed ? ' data-celebrate' : '' ?>>
      <div class="tag-inner">
        <section class="face front"<?= $view === 'result' ? ' aria-hidden="true"' : '' ?>>
          <p class="tag-kicker">A gift tag for</p>
          <div class="tag-name"><?= e($p['codename']) ?></div>
          <div class="tag-rule"></div>
          <p class="tag-event"><?= e($p['event_name']) ?></p>
          <?= seal_svg('seal') ?>
        </section>
        <?php if ($view === 'result'): ?>
        <section class="face back" aria-label="Your recipient">
          <p class="tag-kicker">You're giving to</p>
          <div class="recipient-name"><?= e($result['codename']) ?></div>
          <div class="tag-rule"></div>
          <?php if ($result['wishlist']): ?>
            <ol class="wish-tag"><?php foreach ($result['wishlist'] as $n => $item): ?><li><b><?= (int)$n ?></b><span><?= e($item) ?></span></li><?php endforeach; ?></ol>
          <?php else: ?><p class="tag-event">No wishlist items.</p><?php endif; ?>
          <?php if ($result['colors'] !== ''): ?><p class="tag-event tag-colors">Color: <?= e($result['colors']) ?></p><?php endif; ?>
          <p class="tag-foot">Keep it secret. This link shows the same tag every time.</p>
        </section>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <?php if ($view === 'ready'): ?>
    <form class="reveal-form" method="post" action="/draw/<?= e($token) ?>/reveal" data-reveal>
      <?= csrf_field() ?>
      <button class="btn btn-block">Reveal my recipient</button>
      <p class="hint">You can only do this once. Come back to this link any time to see your tag again.</p>
    </form>
  <?php elseif ($view === 'not_open'): ?>
    <div class="notice"><strong>Not open yet</strong>The draw hasn't opened yet. Check back with this same link once the organizer opens it.</div>
  <?php elseif ($view === 'closed'): ?>
    <div class="notice"><strong>Event closed</strong>This event is closed, so the reveal is no longer available.</div>
  <?php endif; ?>
<?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php';
