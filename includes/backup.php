<?php
declare(strict_types=1);

function backup_dir(): string
{
    return dirname(config('database')['path']) . '/backups';
}

/** Consistent copy of the live database (VACUUM INTO) using its own connection. Returns the new file's path. */
function db_backup(string $label = 'secret-draw', int $keep = 14): string
{
    $dir = backup_dir();
    if (!is_dir($dir) && !mkdir($dir, 0770, true)) {
        throw new RuntimeException("Cannot create backup directory $dir");
    }
    $file = "$dir/$label-" . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.sqlite';
    $pdo = new PDO('sqlite:' . config('database')['path']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("VACUUM INTO '" . str_replace("'", "''", $file) . "'");
    $pdo = null;

    $all = glob("$dir/$label-*.sqlite") ?: [];
    sort($all); // timestamped names sort oldest-first
    foreach (array_slice($all, 0, max(0, count($all) - $keep)) as $old) {
        @unlink($old);
    }
    return $file;
}

/** Best-effort backup before a risky step. */
function backup_before(string $reason): void
{
    try {
        db_backup('before-' . $reason, 20);
    } catch (Throwable $e) {
        error_log("Backup before $reason failed: " . $e->getMessage());
    }
}

/** Throws unless $file is an intact Secret Draw database. */
function db_verify(string $file): void
{
    if (!is_file($file)) {
        throw new RuntimeException('Backup file not found.');
    }
    $pdo = new PDO('sqlite:' . $file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    try {
        if ($pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException('Integrity check failed.');
        }
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['admin_users', 'events', 'participants', 'wishlists', 'audit_log', 'rate_limits'] as $t) {
            if (!in_array($t, $tables, true)) {
                throw new RuntimeException("Missing table: $t");
            }
        }
        if ($pdo->query('PRAGMA foreign_key_check')->fetchAll()) {
            throw new RuntimeException('Foreign key violations found.');
        }
    } catch (PDOException $e) {
        throw new RuntimeException('Not a valid SQLite database.', 0, $e); // e.g. "file is not a database"
    } finally {
        $pdo = null;
    }
}

/** Verifies the backup, saves a safety copy of the current database, then replaces it. Stop web traffic first. */
function db_restore(string $file): void
{
    db_verify($file);
    $target = config('database')['path'];
    if (is_file($target)) {
        db_backup('pre-restore', 20);
    }
    $tmp = $target . '.restore-tmp';
    if (!copy($file, $tmp) || !rename($tmp, $target)) {
        @unlink($tmp);
        throw new RuntimeException('Could not replace the database file (is it locked by the web server?).');
    }
}
