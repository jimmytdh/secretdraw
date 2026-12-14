<?php
// Usage: php bin/init-db.php   (safe to re-run; schema uses IF NOT EXISTS)
declare(strict_types=1);
require __DIR__ . '/../includes/helpers.php';
bootstrap();

$path = config('database')['path'];
if (!is_dir(dirname($path))) {
    mkdir(dirname($path), 0775, true);
}
db()->exec(file_get_contents(config('database')['schema']));
echo "Database ready: $path\n";
