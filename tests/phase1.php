<?php
// Usage: php tests/phase1.php   — Phase 1 acceptance checks on a throwaway DB.
declare(strict_types=1);
$tmp = sys_get_temp_dir() . '/sd-test-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv("SECRET_DRAW_DB=$tmp");
require __DIR__ . '/../includes/helpers.php';
bootstrap();

function check(string $name, bool $ok): void
{
    echo ($ok ? 'PASS' : 'FAIL') . " $name\n";
    if (!$ok) { $GLOBALS['failed'] = true; }
}

db()->exec(file_get_contents(config('database')['schema']));

$tables = db()->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
sort($tables);
check('six tables created', $tables === ['admin_users', 'audit_log', 'events', 'participants', 'rate_limits', 'wishlists']);

db()->prepare('INSERT INTO events (event_name) VALUES (?)')->execute(['Test']);
$ev = db()->query('SELECT * FROM events')->fetch();
check('insert/retrieve event, default draft', $ev['event_name'] === 'Test' && $ev['status'] === 'draft');

check('foreign keys enabled', (int)db()->query('PRAGMA foreign_keys')->fetchColumn() === 1);

try { db()->exec("INSERT INTO participants (event_id, real_name, codename) VALUES (999, 'a', 'b')"); $fk = false; }
catch (PDOException) { $fk = true; }
check('FK violation rejected', $fk);

try { db()->exec("INSERT INTO participants (id, event_id, real_name, codename, recipient_id) VALUES (50, {$ev['id']}, 'a', 'b', 50)"); $self = false; }
catch (PDOException) { $self = true; }
check('self-assignment rejected', $self);

$web = realpath(__DIR__ . '/../public');
check('db path outside public/', !str_starts_with((string)realpath(config('database')['path']), $web));

@unlink($tmp); // Windows keeps the file locked until exit
exit(empty($GLOBALS['failed']) ? 0 : 1);
