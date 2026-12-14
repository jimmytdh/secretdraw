<?php
// APP_ENV=production hides errors from the browser; they are always logged to storage/logs.
return [
    'env'    => 'development', // plain HTTP on the LAN; 'production' forces HTTPS
    'name'   => 'Secret Draw',
    // Salts the stored IP hash in rate_limits. Set APP_SECRET in production.
    'secret' => 'ea0b57fa2e4c3c0d1d018ac221642029b720135d6f315f57f28ec6b8c99b55c6',
    // Public base URL, e.g. https://draw.example.com (no trailing slash). Required in production: used for the
    // HTTPS redirect and for participant links, so a forged Host header can't poison either.
    'url'    => 'http://192.168.5.2:91',
    // Set TRUST_PROXY=1 only behind a reverse proxy that sets X-Forwarded-Proto and strips client-supplied copies.
    'trust_proxy' => getenv('TRUST_PROXY') === '1',
    'log'    => __DIR__ . '/../storage/logs/app.log',
];
