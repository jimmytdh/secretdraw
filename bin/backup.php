<?php
// Usage: php bin/backup.php [keep=14]   — schedule daily (cron / Task Scheduler). Output: storage/backups/
declare(strict_types=1);
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/backup.php';
bootstrap();
echo 'Backup written: ' . db_backup('secret-draw', (int)($argv[1] ?? 14)) . "\n";
