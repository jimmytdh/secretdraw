<?php
// One-time web installer for hosts without a command line. Creates the database, the first admin and
// config/local.php, then deletes itself. Refuses to run once an admin exists.
declare(strict_types=1);
require __DIR__ . '/../includes/helpers.php';

$msg = '';
$done = false;
if (!extension_loaded('pdo_sqlite')) {
    exit('This host has no pdo_sqlite extension, which Secret Draw needs. Pick a host that provides it.');
}
$dbPath = config('database')['path'];
@mkdir(dirname($dbPath) . '/logs', 0775, true);
@mkdir(dirname($dbPath) . '/backups', 0775, true);
try {
    db()->exec(file_get_contents(config('database')['schema']));
    $has = (int)db()->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() > 0;
} catch (Throwable $ex) {
    exit('Cannot write the database. Make the storage/ folder writable (permissions 755 or 775). ' . htmlspecialchars($ex->getMessage()));
}
if ($has) {
    http_response_code(403);
    exit('Already set up. Delete setup.php from the server.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim((string)($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    if ($user === '' || strlen($pass) < 12) {
        $msg = 'Username is required and the password must be at least 12 characters.';
    } else {
        db()->prepare('INSERT INTO admin_users (username, password_hash) VALUES (?, ?)')
            ->execute([$user, password_hash($pass, PASSWORD_DEFAULT)]);
        $https = is_https();
        $url = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $local = ['env' => $https ? 'production' : 'development', 'secret' => bin2hex(random_bytes(32)), 'url' => $url];
        file_put_contents(__DIR__ . '/../config/local.php', '<?php return ' . var_export($local, true) . ";\n");
        @unlink(__FILE__);
        $done = true;
    }
}
?><!doctype html>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Secret Draw setup</title>
<link rel="stylesheet" href="/assets/app.css">
<div class="auth-card">
<?php if ($done): ?>
  <h1>All set</h1>
  <p>Admin created.<?= is_file(__FILE__) ? ' <b>Delete setup.php from the server now.</b>' : ' The installer removed itself.' ?></p>
  <a class="btn" href="/admin/login">Go to sign in</a>
<?php else: ?>
  <h1>Set up Secret Draw</h1>
  <p class="muted">Create the first admin. Do this right away; anyone who opens this page first could claim the admin account.</p>
  <?php if ($msg): ?><div class="errors" role="alert"><p><?= htmlspecialchars($msg) ?></p></div><?php endif; ?>
  <form method="post">
    <label class="field"><span>Admin username</span><input name="username" required autocomplete="username"></label>
    <label class="field"><span>Password (12+ characters)</span><input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
    <button class="btn btn-block">Create admin</button>
  </form>
<?php endif; ?>
</div>
