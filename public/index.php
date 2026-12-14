<?php
declare(strict_types=1);
require __DIR__ . '/../includes/helpers.php';
bootstrap();

try {
    db()->query('SELECT 1')->fetchColumn();
} catch (Throwable $ex) {
    error_log($ex->getMessage());
    http_response_code(500);
    exit('Service unavailable.'); // generic in all envs; details are in the log
}

$title = config('app')['name'];
$page = 'auth';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-card">
  <?= seal_svg('seal') ?>
  <h1>Secret Draw</h1>
  <p class="muted">A private gift exchange for your group. If you have a personal link, open it to find out who you're giving to.</p>
  <a class="btn" href="/admin/login">Organizer sign in</a>
</div>
<?php require __DIR__ . '/../includes/footer.php';
