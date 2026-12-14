<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
bootstrap();
session_boot();

if (!empty($_SESSION['admin_id'])) {
    redirect('/admin/dashboard');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (rate_limited('admin_login')) {
        rate_block_page();
    }
    $user = trim((string)($_POST['username'] ?? ''));
    $id = admin_authenticate($user, (string)($_POST['password'] ?? ''));
    if ($id !== null) {
        admin_login($id);
        audit('login_success');
        redirect('/admin/dashboard');
    }
    rate_fail('admin_login');
    audit('login_failed', null, null, 'username=' . mb_substr($user, 0, 50)); // never log the password
    $error = 'Invalid username or password.'; // generic on purpose
}

$title = 'Sign in';
$page = 'auth';
require __DIR__ . '/../../includes/header.php';
?>
<div class="auth-card">
  <?= seal_svg('seal') ?>
  <h1>Organizer sign in</h1>
  <p class="muted">Manage events, participants and assignments.</p>
  <?php if ($error): ?><div class="errors" role="alert"><p><?= e($error) ?></p></div><?php endif; ?>
  <form method="post" class="panel panel-pad">
    <?= csrf_field() ?>
    <label class="field"><span>Username</span><input name="username" autocomplete="username" required autofocus></label>
    <label class="field"><span>Password</span><input name="password" type="password" autocomplete="current-password" required></label>
    <button class="btn btn-block">Sign in</button>
  </form>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
