<?php
declare(strict_types=1);
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/draw.php';
bootstrap();
draw_headers();
session_boot('sd_draw', '/draw');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Invalid request. Please go back to your link and try again.');
}
$token = (string)($_GET['token'] ?? '');
$p = draw_lookup($token);
$first = false;
if ($p) {
    $first = $p['drawn_at'] === null && $p['event_status'] === 'open';
    draw_reveal((int)$p['id']);
}
// GET shows the right state (result, closed, invalid, ...). ?r=1 only plays the unveiling animation.
redirect('/draw/' . rawurlencode($token) . ($first ? '?r=1' : ''));
