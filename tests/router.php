<?php
// Dev/test router for `php -S`: emulates public/.htaccess.
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = null;
if (preg_match('#^/draw/([^/]+)(/reveal)?$#', $p, $m)) {
    $_GET['token'] = urldecode($m[1]);
    chdir(__DIR__ . '/../public');
    require __DIR__ . '/../public/' . (empty($m[2]) ? 'draw.php' : 'draw-reveal.php');
    return true;
}
if (preg_match('#^/admin/events/(\d+)/export\.csv$#', $p, $m)) {
    $file = 'event-export.php'; $_GET['id'] = $m[1];
} elseif (preg_match('#^/admin/events/(\d+)/([a-z-]+)$#', $p, $m)) {
    $file = "event-$m[2].php"; $_GET['id'] = $m[1];
} elseif (preg_match('#^/admin/participants/(\d+)/([a-z-]+)$#', $p, $m)) {
    $file = "participant-$m[2].php"; $_GET['id'] = $m[1];
} elseif (preg_match('#^/admin/([a-z-]+)$#', $p, $m)) {
    $file = "$m[1].php";
}
if ($file !== null) {
    $path = __DIR__ . "/../public/admin/$file";
    if (!is_file($path)) { http_response_code(404); return true; }
    chdir(dirname($path));
    require $path;
    return true;
}
return false;
