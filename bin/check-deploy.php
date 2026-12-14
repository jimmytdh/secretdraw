<?php
// Usage: php bin/check-deploy.php [https://your.site]   — run with the production environment variables set.
// With a URL it also probes that private files are not served. Exit code 1 if any check FAILs.
declare(strict_types=1);
require __DIR__ . '/../includes/helpers.php';
bootstrap();

$app = config('app');
$dbPath = config('database')['path'];
$fail = false;
$report = function (string $level, string $msg) use (&$fail): void {
    echo str_pad($level, 5) . " $msg\n";
    $fail = $fail || $level === 'FAIL';
};
$check = fn(bool $ok, string $msg, string $level = 'FAIL') => $report($ok ? 'OK' : $level, $msg);

$check(PHP_VERSION_ID >= 80200, 'PHP 8.2+ (' . PHP_VERSION . ')');
$check(extension_loaded('pdo_sqlite'), 'pdo_sqlite extension loaded');
$check($app['env'] === 'production', 'APP_ENV=production');
$check(ini_get('display_errors') === '0' || ini_get('display_errors') === '', 'display_errors is off');
$check(str_starts_with($app['url'], 'https://'), 'APP_URL is an https:// URL');
$check($app['secret'] !== 'dev-only-change-me' && strlen($app['secret']) >= 32, 'APP_SECRET set (32+ chars)');
$check(!str_starts_with((string)realpath(dirname($dbPath)), (string)realpath(__DIR__ . '/../public')), 'database is outside public/');
$check(is_file($dbPath) && is_writable($dbPath) && is_writable(dirname($dbPath)), 'database exists and is writable by PHP');
$check(is_file(__DIR__ . '/../storage/.htaccess'), 'storage/.htaccess present (defence in depth)', 'WARN');
$check(is_dir(dirname($app['log'])) && is_writable(dirname($app['log'])), 'log directory is writable');
try {
    $admins = (int)db()->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    $check($admins > 0, "admin account exists ($admins)");
} catch (Throwable) {
    $report('FAIL', 'cannot read database (run bin/init-db.php?)');
}
$recent = array_filter(glob(dirname($dbPath) . '/backups/*.sqlite') ?: [], fn($f) => filemtime($f) > time() - 2 * 86400);
$check((bool)$recent, 'a backup newer than 48h exists (schedule bin/backup.php)', 'WARN');

if (!empty($argv[1])) {
    $base = rtrim($argv[1], '/');
    $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10, 'follow_location' => 0]]);
    foreach (['/storage/secret-draw.sqlite', '/config/app.php', '/includes/helpers.php', '/database/schema.sql', '/bin/init-db.php', '/.git/config'] as $path) {
        $body = (string)@file_get_contents($base . $path, false, $ctx, 0, 4096);
        $status = (int)(preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m) ? $m[1] : 0);
        $leaked = $status === 200 && (str_contains($body, 'SQLite format') || str_contains($body, '<?php') || str_contains($body, 'CREATE TABLE'));
        $check(!$leaked, "$path not exposed (HTTP $status)");
    }
    $http = preg_replace('#^https:#', 'http:', $base);
    @file_get_contents($http . '/', false, $ctx, 0, 10);
    $loc = implode(' ', array_filter($http_response_header ?? [], fn($h) => stripos($h, 'Location:') === 0));
    $check(stripos($loc, 'https://') !== false, 'plain HTTP redirects to HTTPS');
}
exit($fail ? 1 : 0);
