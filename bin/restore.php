<?php
// Usage: php bin/restore.php <backup-file> --yes   — stop web traffic first. Keeps a pre-restore safety copy.
declare(strict_types=1);
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/backup.php';
bootstrap();
$file = $argv[1] ?? '';
if ($file === '' || ($argv[2] ?? '') !== '--yes') {
    fwrite(STDERR, "Usage: php bin/restore.php <backup-file> --yes\nThis REPLACES the live database.\n");
    exit(1);
}
try {
    db_restore($file);
} catch (Throwable $e) {
    fwrite(STDERR, 'Restore failed: ' . $e->getMessage() . "\n");
    exit(1);
}
echo "Restored from $file\n";
