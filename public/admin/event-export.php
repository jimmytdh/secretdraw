<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/events.php';
require __DIR__ . '/../../includes/participants.php';
require __DIR__ . '/../../includes/reports.php';
bootstrap();
require_admin();

$id = (int)($_GET['id'] ?? 0);
$event = event_get($id) ?? not_found();
$type = (string)($_GET['type'] ?? 'assignments');
if (!in_array($type, ['participants', 'assignments'], true)) {
    not_found();
}
if ($type === 'assignments' && $event['status'] === 'draft') {
    flash('danger', 'Assignments have not been generated yet.');
    redirect("/admin/events/$id/participants");
}

audit('csv_export', $id, null, $type);
$file = "event-$id-$type.csv";
if ($type === 'participants') {
    $rows = array_map(fn($p) => [
        $p['real_name'], $p['codename'], $p['wishlist'][1] ?? '', $p['wishlist'][2] ?? '', $p['wishlist'][3] ?? '', $p['colors'] ?? '',
        $p['drawn_at'] ? 'Revealed' : 'Waiting', $p['drawn_at'] ?? '', link_status($event['status'], $p['drawn_at']),
    ], participants_for_event($id));
    csv_send($file, ['Real name', 'Codename', 'Wishlist 1', 'Wishlist 2', 'Wishlist 3', 'Color', 'Reveal status', 'Revealed at (UTC)', 'Link status'], $rows);
}
$rows = array_map(fn($r) => [
    $r['giver_real_name'], $r['giver_codename'], $r['recipient_real_name'], $r['recipient_codename'],
    $r['recipient_wishlist'][1] ?? '', $r['recipient_wishlist'][2] ?? '', $r['recipient_wishlist'][3] ?? '',
    $r['drawn_at'] ? 'Revealed' : 'Waiting', $r['drawn_at'] ?? '',
], assignment_report($id));
csv_send($file, ['Giver real name', 'Giver codename', 'Recipient real name', 'Recipient codename',
    'Recipient wishlist 1', 'Recipient wishlist 2', 'Recipient wishlist 3', 'Reveal status', 'Revealed at (UTC)'], $rows);
