<?php
// Settings come from environment variables, then config/local.php (written by public/setup.php on shared hosting).
// APP_ENV=production hides errors from the browser (always logged to storage/logs) and forces HTTPS.
$app = [
    'env'    => getenv('APP_ENV') ?: 'development',
    'name'   => 'Secret Draw',
    // Salts the stored IP hash in rate_limits.
    'secret' => getenv('APP_SECRET') ?: 'dev-only-change-me',
    // Public base URL, e.g. https://draw.example.com (no trailing slash). Required (https) in production.
    'url'    => rtrim((string)getenv('APP_URL'), '/'),
    // Set TRUST_PROXY=1 only behind a reverse proxy that sets X-Forwarded-Proto and strips client-supplied copies.
    'trust_proxy' => getenv('TRUST_PROXY') === '1',
    'log'    => __DIR__ . '/../storage/logs/app.log',
];
return is_file(__DIR__ . '/local.php') ? array_merge($app, require __DIR__ . '/local.php') : $app;
