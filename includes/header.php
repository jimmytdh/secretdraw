<?php
/**
 * Page chrome. Set before including:  $title (string), $page ('admin' default | 'auth' | 'draw'), $navActive ('dashboard'|'events').
 */
$page = $page ?? 'admin';
$isAdmin = $page === 'admin' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['admin_id']);
$navActive = $navActive ?? '';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="<?= $page === 'draw' ? 'dark' : 'light' ?>">
  <title><?= e($title ?? config('app')['name']) ?></title>
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Ccircle cx='32' cy='32' r='28' fill='%23C2255C'/%3E%3Ccircle cx='32' cy='28' r='6' fill='white'/%3E%3Cpath d='M29 31h6l2 13H27z' fill='white'/%3E%3C/svg%3E">
  <link rel="stylesheet" href="/assets/app.css">
  <script src="/assets/app.js" defer></script>
</head>
<body class="<?= e($page) ?>">
<?php if ($isAdmin): ?>
<header class="topbar"><div class="topbar-in">
  <a class="brand" href="/admin/dashboard"><?= seal_svg() ?><span>Secret Draw</span></a>
  <nav class="nav" aria-label="Main">
    <a href="/admin/dashboard"<?= $navActive === 'dashboard' ? ' aria-current="page"' : '' ?>>Dashboard</a>
    <a href="/admin/events"<?= $navActive === 'events' ? ' aria-current="page"' : '' ?>>Events</a>
  </nav>
  <form method="post" action="/admin/logout"><?= csrf_field() ?><button class="btn btn-quiet btn-sm">Sign out</button></form>
</div></header>
<main class="shell">
<?php foreach ($_SESSION['flash'] ?? [] as [$type, $msg]): ?>
  <div class="flash<?= $type === 'danger' ? ' flash-danger' : '' ?>" role="<?= $type === 'danger' ? 'alert' : 'status' ?>"<?= $type === 'danger' ? '' : ' data-autodismiss' ?>><?= e($msg) ?></div>
<?php endforeach; unset($_SESSION['flash']); ?>
<?php endif; ?>
