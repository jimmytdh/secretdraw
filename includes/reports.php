<?php
declare(strict_types=1);

/** Per-event participant/drawn/pending counts straight from the database. */
function dashboard_stats(): array
{
    $rows = db()->query(
        'SELECT e.id, e.event_name, e.status, COUNT(p.id) AS participants, COUNT(p.drawn_at) AS drawn
         FROM events e LEFT JOIN participants p ON p.event_id = e.id
         GROUP BY e.id ORDER BY e.id DESC'
    )->fetchAll();
    $totals = ['participants' => 0, 'drawn' => 0, 'pending' => 0];
    foreach ($rows as &$r) {
        $r['participants'] = (int)$r['participants'];
        $r['drawn'] = (int)$r['drawn'];
        $r['pending'] = $r['participants'] - $r['drawn'];
        $totals['participants'] += $r['participants'];
        $totals['drawn'] += $r['drawn'];
        $totals['pending'] += $r['pending'];
    }
    return [$rows, $totals];
}

function recent_audit(int $limit = 10): array
{
    $st = db()->prepare('SELECT a.created_at, a.action, a.event_id, e.event_name
                         FROM audit_log a LEFT JOIN events e ON e.id = a.event_id ORDER BY a.id DESC LIMIT ?');
    $st->execute([$limit]);
    return $st->fetchAll();
}

/** What state a participant's personal link is in, from the event state and whether they revealed. */
function link_status(string $eventStatus, ?string $drawnAt): string
{
    return match (true) {
        $eventStatus === 'draft' || $eventStatus === 'finalized' => 'Not open yet',
        $eventStatus === 'open' => $drawnAt ? 'Used (viewable)' : 'Ready',
        default => $drawnAt ? 'Used (viewable)' : 'Expired',
    };
}

/** Admin report: every giver with their recipient and the recipient's wishlist. */
function assignment_report(int $eventId): array
{
    $st = db()->prepare(
        'SELECT g.real_name AS giver_real_name, g.codename AS giver_codename, g.drawn_at,
                r.id AS recipient_id, r.real_name AS recipient_real_name, r.codename AS recipient_codename
         FROM participants g JOIN participants r ON r.id = g.recipient_id AND r.event_id = g.event_id
         WHERE g.event_id = ? ORDER BY g.real_name COLLATE NOCASE'
    );
    $st->execute([$eventId]);
    $rows = $st->fetchAll();
    $w = db()->prepare('SELECT item_number, item_name FROM wishlists WHERE participant_id = ? ORDER BY item_number');
    foreach ($rows as &$r) {
        $w->execute([$r['recipient_id']]);
        $r['recipient_wishlist'] = $w->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $rows;
}

/** Stops spreadsheet apps from running a cell as a formula (CSV injection). */
function csv_safe(string $v): string
{
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

function csv_send(string $filename, array $header, array $rows): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8 names correctly
    fputcsv($out, $header, ',', '"', '');
    foreach ($rows as $row) {
        fputcsv($out, array_map(fn($v) => csv_safe((string)$v), $row), ',', '"', '');
    }
    fclose($out);
    exit;
}

/** Plain-language names for audit actions shown on the dashboard. */
function audit_label(string $action): string
{
    return [
        'login_success' => 'Signed in', 'login_failed' => 'Failed sign-in', 'logout' => 'Signed out',
        'event_create' => 'Created an event', 'event_edit' => 'Edited an event', 'event_open' => 'Opened an event',
        'event_close' => 'Closed an event', 'assignments_generated' => 'Generated assignments',
        'participant_add' => 'Added a participant', 'participant_update' => 'Updated a participant',
        'participant_delete' => 'Deleted a participant', 'token_regenerate' => 'Made a new personal link',
        'csv_export' => 'Exported a CSV',
    ][$action] ?? $action;
}

/** Event list rows with a progress bar; $rows come from dashboard_stats(). */
function render_event_rows(array $rows): void
{
    echo '<div class="rows">';
    foreach ($rows as $ev) {
        $n = (int)$ev['participants'];
        echo '<a href="/admin/events/', (int)$ev['id'], '/participants"><div><div class="title">', e($ev['event_name']), '</div>',
            '<div class="meta">', pill($ev['status']), '<span>', $n, $n === 1 ? ' participant' : ' participants', '</span>',
            $n ? '<span>' . (int)$ev['drawn'] . ' revealed</span>' : '', '</div></div>',
            '<div class="side"><div class="bar" role="img" aria-label="', (int)$ev['drawn'], ' of ', $n, ' revealed"><i class="', pct_class((int)$ev['drawn'], $n), '"></i></div></div></a>';
    }
    echo '</div>';
}
