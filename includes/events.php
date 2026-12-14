<?php
declare(strict_types=1);

function event_get(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM events WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function events_list(): array
{
    return db()->query(
        'SELECT e.*, (SELECT COUNT(*) FROM participants p WHERE p.event_id = e.id) AS participant_count
         FROM events e ORDER BY e.id DESC'
    )->fetchAll();
}

/** @return array{0: array{name:string,description:string}, 1: string[]} clean input and errors */
function event_input(array $post): array
{
    $name = trim((string)($post['event_name'] ?? ''));
    $desc = trim((string)($post['description'] ?? ''));
    $errors = [];
    if ($name === '') {
        $errors[] = 'Event name is required.';
    } elseif (mb_strlen($name) > 100) {
        $errors[] = 'Event name must be 100 characters or fewer.';
    }
    if (mb_strlen($desc) > 500) {
        $errors[] = 'Description must be 500 characters or fewer.';
    }
    return [['name' => $name, 'description' => $desc], $errors];
}

function event_create(array $in): int
{
    db()->prepare('INSERT INTO events (event_name, description) VALUES (?, ?)')
        ->execute([$in['name'], $in['description'] === '' ? null : $in['description']]);
    return (int)db()->lastInsertId();
}

function event_update(int $id, array $in): void
{
    db()->prepare("UPDATE events SET event_name = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'draft'")
        ->execute([$in['name'], $in['description'] === '' ? null : $in['description'], $id]);
}

/** Only an open event can be closed. Returns whether a row changed. */
function event_close(int $id): bool
{
    $st = db()->prepare("UPDATE events SET status = 'closed', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'open'");
    $st->execute([$id]);
    return $st->rowCount() === 1;
}
