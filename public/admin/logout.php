<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/auth.php';
bootstrap();
require_admin();
csrf_require();
audit('logout');
admin_logout();
redirect('/admin/login');
