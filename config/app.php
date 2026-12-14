<?php
// APP_ENV=production hides errors from the browser; they are always logged to storage/logs.
return [
    'env'    => getenv('APP_ENV') ?: 'development',
    'name'   => 'Secret Draw',
    // Salts the stored IP hash in rate_limits. Set APP_SECRET in production.
    'secret' => getenv('APP_SECRET') ?: 'dev-only-change-me',
    // Public base URL, e.g. https://draw.example.com (no trailing slash). Required in production: used for the
    // HTTPS redirect and for participant links, so a forged Host header can't poison either.
    'url'    => rtrim((string)getenv('APP_URL'), '/'),
    // Set TRUST_PROXY=1 only behind a reverse proxy that sets X-Forwarded-Proto and strips client-supplied copies.
    'trust_proxy' => getenv('TRUST_PROXY') === '1',
    'log'    => __DIR__ . '/../storage/logs/app.log',
];
