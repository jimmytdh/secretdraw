<?php
declare(strict_types=1);

/**
 * Shuffle ids (Fisher-Yates with random_int) and link each to the next, last to first.
 * Always a valid one-cycle permutation with no self-assignment; not uniform over all derangements
 * (shortcut: fine for small events; swap in a uniform derangement sampler only if that is ever required).
 * @return array<int,int> giverId => recipientId
 */
function assignment_build(array $ids): array
{
    $n = count($ids);
    if ($n < 2) {
        throw new InvalidArgumentException('At least two participants are required.');
    }
    $s = array_values($ids);
    for ($i = $n - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
    }
    $map = [];
    foreach ($s as $i => $giver) {
        $map[$giver] = $s[($i + 1) % $n];
    }
    return $map;
}

/** True only if $map is a one-to-one mapping of $ids onto themselves with nobody giving to themselves. */
function assignment_map_valid(array $ids, array $map): bool
{
    if (count($ids) < 2 || count($map) !== count($ids)) {
        return false;
    }
    foreach ($map as $giver => $recipient) {
        if ($giver === $recipient || !in_array($giver, $ids, true) || !in_array($recipient, $ids, true)) {
            return false;
        }
    }
    return count(array_unique($map)) === count($ids);
}

/** Checks on the data as stored (used after saving and before opening). Returns error messages. */
function assignment_integrity_errors(int $eventId): array
{
    $one = function (string $sql) use ($eventId): int {
        $st = db()->prepare($sql);
        $st->execute([$eventId]);
        return (int)$st->fetchColumn();
    };
    $errors = [];
    $total = $one('SELECT COUNT(*) FROM participants WHERE event_id = ?');
    if ($total < 2) {
        $errors[] = 'At least two participants are required.';
    }
    if ($one('SELECT COUNT(*) FROM participants WHERE event_id = ? AND recipient_id IS NULL') > 0) {
        $errors[] = 'Every participant must have a recipient.';
    }
    if ($one('SELECT COUNT(*) FROM participants WHERE event_id = ? AND recipient_id = id') > 0) {
        $errors[] = 'A participant is assigned to themselves.';
    }
    if ($one('SELECT COUNT(*) FROM participants g JOIN participants r ON r.id = g.recipient_id
              WHERE g.event_id = ? AND r.event_id <> g.event_id') > 0) {
        $errors[] = 'A recipient belongs to a different event.';
    }
    if ($one('SELECT COUNT(DISTINCT recipient_id) FROM participants WHERE event_id = ? AND recipient_id IS NOT NULL')
        !== $one('SELECT COUNT(*) FROM participants WHERE event_id = ? AND recipient_id IS NOT NULL')) {
        $errors[] = 'A participant is assigned to more than one giver.';
    }
    if ($one('SELECT COUNT(*) FROM participants WHERE event_id = ? AND token_hash IS NULL') > 0) {
        $errors[] = 'A participant has no valid link token.';
    }
    return $errors;
}

/** Pre-save checks on the draft participants: wishlist completeness, minimum count. */
function assignment_precondition_errors(int $eventId): array
{
    $people = participants_for_event($eventId);
    if (count($people) < 2) {
        return ['At least two participants are required.'];
    }
    $errors = [];
    foreach ($people as $p) {
        if (!isset($p['wishlist'][1], $p['wishlist'][2])) {
            $errors[] = "{$p['real_name']} needs at least wishlist items 1 and 2.";
        }
    }
    return $errors;
}

/** Runs $fn in one write-locked transaction; rolls back and returns errors on any failure. */
function assignment_transaction(callable $fn): array
{
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE'); // takes the write lock now, so concurrent requests queue and re-check state
    try {
        $errors = $fn();
        if ($errors) {
            $pdo->exec('ROLLBACK');
            return $errors;
        }
        $pdo->exec('COMMIT');
        return [];
    } catch (Throwable $e) {
        try {
            $pdo->exec('ROLLBACK'); // inTransaction() can't see a raw BEGIN IMMEDIATE, so always try
        } catch (Throwable) {
            // SQLite already rolled back on its own
        }
        error_log('Assignment transaction failed: ' . $e->getMessage());
        return ['Something went wrong. Nothing was changed.'];
    }
}

/** Generate, validate, save and finalize in one transaction. Returns error messages ([] = success). */
function assignment_finalize(int $eventId): array
{
    return assignment_transaction(function () use ($eventId): array {
        $event = event_get($eventId); // re-read inside the lock
        if (!$event || $event['status'] !== 'draft') {
            return ['Assignments can only be generated once, while the event is a draft.'];
        }
        if ($errors = assignment_precondition_errors($eventId)) {
            return $errors;
        }
        $ids = array_map(fn($p) => (int)$p['id'], participants_for_event($eventId));
        $map = assignment_build($ids);
        if (!assignment_map_valid($ids, $map)) {
            return ['Generated assignment was invalid. Nothing was changed.'];
        }
        $pdo = db();
        $pdo->prepare('UPDATE participants SET recipient_id = NULL WHERE event_id = ?')->execute([$eventId]);
        $up = $pdo->prepare('UPDATE participants SET recipient_id = ? WHERE id = ? AND event_id = ?');
        foreach ($map as $giver => $recipient) {
            $up->execute([$recipient, $giver, $eventId]);
        }
        if ($errors = assignment_integrity_errors($eventId)) {
            return $errors;
        }
        $st = $pdo->prepare("UPDATE events SET status = 'finalized', finalized_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                             WHERE id = ? AND status = 'draft'");
        $st->execute([$eventId]);
        return $st->rowCount() === 1 ? [] : ['Event state changed. Nothing was changed.'];
    });
}

/** finalized -> open, after re-running the integrity checks. */
function event_open(int $eventId): array
{
    return assignment_transaction(function () use ($eventId): array {
        $event = event_get($eventId);
        if (!$event || $event['status'] !== 'finalized') {
            return ['Only a finalized event can be opened.'];
        }
        if ($errors = assignment_integrity_errors($eventId)) {
            return $errors;
        }
        $st = db()->prepare("UPDATE events SET status = 'open', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'finalized'");
        $st->execute([$eventId]);
        return $st->rowCount() === 1 ? [] : ['Event state changed.'];
    });
}
