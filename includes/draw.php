<?php
declare(strict_types=1);
require_once __DIR__ . '/assignments.php'; // assignment_transaction()

/** Headers for pages whose URL contains a secret token. */
function draw_headers(): void
{
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer'); // keeps the token out of Referer when loading the CDN assets
    header('X-Robots-Tag: noindex, nofollow');
}

/**
 * Participant (plus event_name/event_status) for a raw token, or null. Invalid attempts are rate-limited
 * and indistinguishable from each other.
 */
function draw_lookup(string $token): ?array
{
    if (rate_limited('draw_token')) {
        rate_block_page();
    }
    if (preg_match('/^[0-9a-f]{64}$/', $token)) {
        $st = db()->prepare('SELECT p.id, p.codename, p.recipient_id, p.drawn_at, e.event_name, e.status AS event_status
                             FROM participants p JOIN events e ON e.id = p.event_id WHERE p.token_hash = ?');
        $st->execute([hash('sha256', $token)]);
        if ($row = $st->fetch()) {
            return $row;
        }
    }
    rate_fail('draw_token');
    return null;
}

/** open + not yet drawn -> record drawn_at once. Idempotent: repeated/concurrent calls never change anything else. */
function draw_reveal(int $participantId): void
{
    assignment_transaction(function () use ($participantId): array {
        $st = db()->prepare('SELECT p.recipient_id, p.drawn_at, e.status FROM participants p
                             JOIN events e ON e.id = p.event_id WHERE p.id = ?');
        $st->execute([$participantId]);
        $row = $st->fetch();
        if (!$row || $row['drawn_at'] !== null || $row['status'] !== 'open') {
            return []; // nothing to do; the page shows the right state
        }
        if ($row['recipient_id'] === null) {
            error_log("Integrity: participant $participantId has no recipient");
            return ['Missing assignment.'];
        }
        db()->prepare('UPDATE participants SET drawn_at = CURRENT_TIMESTAMP WHERE id = ? AND drawn_at IS NULL')
            ->execute([$participantId]);
        return [];
    });
}

/** The giver's fixed recipient: codename, colors + wishlist (position => item). Null if missing or inconsistent. */
function draw_result(int $participantId): ?array
{
    $st = db()->prepare('SELECT r.id, r.codename, r.colors FROM participants g
                         JOIN participants r ON r.id = g.recipient_id AND r.event_id = g.event_id
                         WHERE g.id = ?');
    $st->execute([$participantId]);
    $r = $st->fetch();
    if (!$r) {
        error_log("Integrity: participant $participantId has no valid recipient");
        return null;
    }
    $w = db()->prepare('SELECT item_number, item_name FROM wishlists WHERE participant_id = ? ORDER BY item_number');
    $w->execute([$r['id']]);
    return ['codename' => $r['codename'], 'colors' => (string)$r['colors'], 'wishlist' => $w->fetchAll(PDO::FETCH_KEY_PAIR)];
}
