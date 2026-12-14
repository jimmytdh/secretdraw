<?php
// Usage: php bin/create-admin.php
// Prompts on stdin (input is visible in the terminal; don't pass the password as an argument).
declare(strict_types=1);
require __DIR__ . '/../includes/helpers.php';
bootstrap();

function ask(string $q): string { echo $q; return trim((string)fgets(STDIN)); }

$user = ask('Admin username: ');
$pass = ask('Password (min 12 chars): ');
if ($user === '' || strlen($pass) < 12) {
    fwrite(STDERR, "Username required and password must be at least 12 characters.\n");
    exit(1);
}
try {
    db()->prepare('INSERT INTO admin_users (username, password_hash) VALUES (?, ?)')
        ->execute([$user, password_hash($pass, PASSWORD_DEFAULT)]);
} catch (PDOException) {
    fwrite(STDERR, "Could not create admin (username already exists?).\n");
    exit(1);
}
echo "Admin '$user' created.\n";
