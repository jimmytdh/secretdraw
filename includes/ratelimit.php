<?php
declare(strict_types=1);

const RATE_MAX = 10;        // failures allowed ...
const RATE_WINDOW = 15 * 60; // ... per this many seconds, per scope + IP

function rate_ip_hash(): string
{
    return hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'cli') . config('app')['secret']);
}

function rate_limited(string $scope): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM rate_limits WHERE scope = ? AND ip_hash = ? AND attempted_at > ?');
    $st->execute([$scope, rate_ip_hash(), gmdate('Y-m-d H:i:s', time() - RATE_WINDOW)]);
    return (int)$st->fetchColumn() >= RATE_MAX;
}

function rate_fail(string $scope): void
{
    db()->prepare('INSERT INTO rate_limits (scope, ip_hash, attempted_at) VALUES (?, ?, ?)')
        ->execute([$scope, rate_ip_hash(), gmdate('Y-m-d H:i:s')]);
    // opportunistic cleanup keeps the table small
    db()->prepare('DELETE FROM rate_limits WHERE attempted_at < ?')
        ->execute([gmdate('Y-m-d H:i:s', time() - RATE_WINDOW)]);
}

function rate_block_page(): never
{
    http_response_code(429);
    exit('Too many attempts. Try again later.');
}
