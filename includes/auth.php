<?php
declare(strict_types=1);
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/ratelimit.php';

function session_boot(string $name = 'sd_admin', string $path = '/'): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name($name);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $path,
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/** Returns the admin id on success, null otherwise. Same work either way to avoid a username-timing oracle. */
function admin_authenticate(string $username, string $password): ?int
{
    static $dummy = null;
    $dummy ??= password_hash('x', PASSWORD_DEFAULT);

    $st = db()->prepare('SELECT id, password_hash FROM admin_users WHERE username = ?');
    $st->execute([$username]);
    $row = $st->fetch();

    $ok = password_verify($password, $row['password_hash'] ?? $dummy);
    return ($row && $ok) ? (int)$row['id'] : null;
}

function admin_login(int $adminId): void
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = $adminId;
    unset($_SESSION['csrf']); // fresh CSRF token for the new session
}

function admin_logout(): void
{
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
        'httponly' => $p['httponly'], 'samesite' => $p['samesite'],
    ]);
    session_destroy();
}

function require_admin(): int
{
    session_boot();
    if (empty($_SESSION['admin_id'])) {
        redirect('/admin/login');
    }
    return (int)$_SESSION['admin_id'];
}

/** Entry point for every state-changing admin handler: admin session + POST + CSRF. */
function admin_post(): int
{
    $id = require_admin();
    csrf_require();
    return $id;
}
