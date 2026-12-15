<?php
declare(strict_types=1);

function config(string $name): array
{
    static $cache = [];
    return $cache[$name] ??= require __DIR__ . "/../config/$name.php";
}

function bootstrap(): void
{
    $app = config('app');
    error_reporting(E_ALL);
    ini_set('display_errors', $app['env'] === 'production' ? '0' : '1');
    ini_set('log_errors', '1');
    ini_set('error_log', $app['log']);

    if (PHP_SAPI !== 'cli') {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        // Everything is self-hosted and there are no inline scripts/styles/handlers.
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        if ($app['env'] === 'production') {
            enforce_https($app);
        }
    }
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return config('app')['trust_proxy'] && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function enforce_https(array $app): void
{
    if (!str_starts_with($app['url'], 'https://')) {
        error_log('APP_URL must be set to an https:// URL in production.');
        http_response_code(500);
        exit('Service unavailable.');
    }
    if (!is_https()) {
        header('Location: ' . $app['url'] . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
    header('Strict-Transport-Security: max-age=31536000');
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . config('database')['path'], null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON'); // per-connection in SQLite
        // Databases created before `colors` existed (live servers, restored backups) never re-run the schema.
        $cols = $pdo->query('PRAGMA table_info(participants)')->fetchAll(PDO::FETCH_COLUMN, 1);
        if ($cols && !in_array('colors', $cols, true)) {
            $pdo->exec('ALTER TABLE participants ADD COLUMN colors TEXT');
        }
    }
    return $pdo;
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function audit(string $action, ?int $eventId = null, ?int $participantId = null, ?string $detail = null): void
{
    db()->prepare('INSERT INTO audit_log (admin_id, event_id, participant_id, action, detail) VALUES (?, ?, ?, ?, ?)')
        ->execute([$_SESSION['admin_id'] ?? null, $eventId, $participantId, $action, $detail]);
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function not_found(): never
{
    http_response_code(404);
    exit('Not found.');
}

function base_url(): string
{
    return config('app')['url'] ?: (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

/** The brand mark: a wax seal with a keyhole. Inline so it needs no extra request. */
function seal_svg(string $class = ''): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 64 64" aria-hidden="true" focusable="false">'
        . '<circle cx="32" cy="32" r="29" fill="none" stroke="#C2255C" stroke-width="5" stroke-dasharray="7 4.2"/>'
        . '<circle cx="32" cy="32" r="26" fill="#C2255C"/>'
        . '<circle cx="32" cy="32" r="21" fill="none" stroke="#fff" stroke-opacity=".45" stroke-width="1.5"/>'
        . '<circle cx="32" cy="28" r="6" fill="#fff"/><path d="M29 31h6l2 13H27z" fill="#fff"/></svg>';
}

function pill(string $status, ?string $label = null): string
{
    return '<span class="pill pill-' . e($status) . '">' . e($label ?? ucfirst($status)) . '</span>';
}

/** Width class for a progress bar (steps of 5%). */
function pct_class(int $part, int $whole): string
{
    return 'w-' . ($whole > 0 ? (int)(round($part / $whole * 20) * 5) : 0);
}
