<?php
declare(strict_types=1);

const NAME_MAX = 100;
const CODENAME_MAX = 50;
const WISH_MAX = 100;
const COLORS_MAX = 100;

function participant_get(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM participants WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/**
 * Participants with their wishlists (position => item) attached, for admin views only.
 * $q matches real name or codename; $status is '' (all), 'drawn' or 'pending'.
 */
function participants_for_event(int $eventId, string $q = '', string $status = ''): array
{
    $sql = "SELECT id, real_name, codename, colors, drawn_at,
            (SELECT r.real_name || ' (' || r.codename || ')' FROM participants r WHERE r.id = participants.recipient_id) AS manito
            FROM participants WHERE event_id = ?";
    $args = [$eventId];
    if ($q !== '') {
        $sql .= " AND (real_name LIKE ? ESCAPE '\\' OR codename LIKE ? ESCAPE '\\')";
        $like = '%' . addcslashes($q, '%_\\') . '%';
        array_push($args, $like, $like);
    }
    if ($status === 'drawn') {
        $sql .= ' AND drawn_at IS NOT NULL';
    } elseif ($status === 'pending') {
        $sql .= ' AND drawn_at IS NULL';
    }
    $st = db()->prepare($sql . ' ORDER BY real_name COLLATE NOCASE');
    $st->execute($args);
    $rows = $st->fetchAll();
    $w = db()->prepare('SELECT item_number, item_name FROM wishlists WHERE participant_id = ? ORDER BY item_number');
    foreach ($rows as &$r) {
        $w->execute([$r['id']]);
        $r['wishlist'] = $w->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $rows;
}

function participant_input(array $post): array
{
    $wish = [];
    $raw = is_array($post['wishlist'] ?? null) ? $post['wishlist'] : [];
    foreach ([1, 2, 3] as $n) {
        $v = is_string($raw[$n] ?? null) ? trim($raw[$n]) : '';
        if ($v !== '') {
            $wish[$n] = $v; // blanks are simply not stored; completeness is enforced at finalization
        }
    }
    return [
        'real_name' => is_string($post['real_name'] ?? null) ? trim($post['real_name']) : '',
        'codename'  => is_string($post['codename'] ?? null) ? trim($post['codename']) : '',
        'wishlist'  => $wish,
        'colors'    => is_string($post['colors'] ?? null) ? trim($post['colors']) : '',
    ];
}

/** @return string[] error messages */
function participant_errors(int $eventId, array $in, ?int $excludeId = null): array
{
    $errors = [];
    foreach ([['real_name', 'Real name', NAME_MAX], ['codename', 'Codename', CODENAME_MAX]] as [$f, $label, $max]) {
        if ($in[$f] === '') {
            $errors[] = "$label is required.";
        } elseif (mb_strlen($in[$f]) > $max) {
            $errors[] = "$label must be $max characters or fewer.";
        }
    }
    foreach ([1, 2] as $n) {
        if (!isset($in['wishlist'][$n])) {
            $errors[] = "Wishlist item $n is required.";
        }
    }
    foreach ($in['wishlist'] as $n => $item) {
        if (mb_strlen($item) > WISH_MAX) {
            $errors[] = "Wishlist item $n must be " . WISH_MAX . ' characters or fewer.';
        }
    }
    if (mb_strlen($in['colors'] ?? '') > COLORS_MAX) {
        $errors[] = 'Color must be ' . COLORS_MAX . ' characters or fewer.';
    }
    $st = db()->prepare('SELECT real_name, codename FROM participants WHERE event_id = ? AND id <> ?');
    $st->execute([$eventId, $excludeId ?? 0]);
    foreach ($st->fetchAll() as $o) {
        if ($in['real_name'] !== '' && mb_strtolower($o['real_name']) === mb_strtolower($in['real_name'])) {
            $errors[] = 'Another participant in this event already has that real name.';
        }
        if ($in['codename'] !== '' && mb_strtolower($o['codename']) === mb_strtolower($in['codename'])) {
            $errors[] = 'Another participant in this event already has that codename.';
        }
    }
    return array_values(array_unique($errors));
}

function save_wishlist(int $participantId, array $wish): void
{
    db()->prepare('DELETE FROM wishlists WHERE participant_id = ?')->execute([$participantId]);
    $ins = db()->prepare('INSERT INTO wishlists (participant_id, item_number, item_name) VALUES (?, ?, ?)');
    foreach ($wish as $n => $item) {
        $ins->execute([$participantId, $n, $item]);
    }
}

function new_token(): string
{
    return bin2hex(random_bytes(32));
}

function draw_url(string $token): string
{
    return base_url() . '/draw/' . $token;
}

/** Creates the participant and returns [id, rawToken]. Only the SHA-256 hash is stored. */
function participant_create(int $eventId, array $in): array
{
    $token = new_token();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO participants (event_id, real_name, codename, colors, token_hash) VALUES (?, ?, ?, ?, ?)')
            ->execute([$eventId, $in['real_name'], $in['codename'], $in['colors'] ?? '', hash('sha256', $token)]);
        $id = (int)$pdo->lastInsertId();
        save_wishlist($id, $in['wishlist']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return [$id, $token];
}

function participant_update(int $id, array $in): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE participants SET real_name = ?, codename = ?, colors = ? WHERE id = ?')
            ->execute([$in['real_name'], $in['codename'], $in['colors'] ?? '', $id]);
        save_wishlist($id, $in['wishlist']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function participant_delete(int $id): void
{
    db()->prepare('DELETE FROM participants WHERE id = ?')->execute([$id]); // wishlists cascade
}

/** Replaces the token hash (old link dies immediately) and returns the new raw token. */
function participant_regenerate_token(int $id): string
{
    $token = new_token();
    db()->prepare('UPDATE participants SET token_hash = ? WHERE id = ?')->execute([hash('sha256', $token), $id]);
    return $token;
}
