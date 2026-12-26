<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/assets.php';
$navUser=current_user();
$currentPath=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$navLinks=$navUser ? ($navUser['role']==='admin' ? [
    '/admin/admin_dashboard.php'=>'Dashboard', '/admin/manage_supervisors.php'=>'Supervisors',
    '/admin/manage_workers.php'=>'Workers', '/admin/manage_helmets.php'=>'Helmets'
] : ['/supervisor/supervisor_dashboard.php'=>'Dashboard','/supervisor/alert_history.php'=>'Alert history']) : [
    '/'=>'Overview','/admin/admin_login.php'=>'Admin login','/supervisor/supervisor_login.php'=>'Supervisor login'
];
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title ?? 'Smart Helmet') ?> · NexByte</title>
<link rel="stylesheet" href="<?= e(asset_url('/assets/vendor/tabler/tabler.min.css')) ?>"><link rel="stylesheet" href="<?= e(asset_url('/assets/style.css')) ?>">
</head><body class="<?= !empty($isLanding)?'landing-page':'workspace-page' ?>"><a href="#main-content" class="skip-link">Skip to content</a><div class="page"><div class="announcement"><div class="container-xl"><span class="announcement-dot" aria-hidden="true"></span> Connected helmets. Safer workplaces.<span class="announcement-meta">NEXBYTE / CSE299</span></div></div>
<header class="navbar navbar-expand-md d-print-none"><div class="container-xl">
<a class="navbar-brand fw-bold" href="/"><span class="brand-mark" aria-hidden="true">N</span> NexByte <span class="text-secondary fw-normal ms-1 small">/ Smart Helmet</span></a>
<div class="navbar-nav flex-row ms-auto align-items-center gap-3">
<?php if ($navUser): ?><div class="d-none d-sm-block text-end"><div class="fw-semibold"><?= e($navUser['name']) ?></div><div class="text-secondary small"><?= e(ucfirst($navUser['role'])) ?></div></div>
<form method="post" action="/actions/logout.php" class="m-0"><?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm">Logout</button></form>
<?php else: ?><span class="header-label">WORKFORCE SAFETY</span><?php endif; ?>
</div></div></header>
<nav class="navbar navbar-expand d-print-none portal-navigation" aria-label="Main navigation"><div class="container-xl"><ul class="navbar-nav flex-row flex-wrap gap-1">
<?php foreach($navLinks as $url=>$label): $active=$currentPath===$url || ($url==='/' && $currentPath==='/index.php'); ?>
<li class="nav-item"><a class="nav-link<?= $active?' active':'' ?>" href="<?= e($url) ?>"<?= $active?' aria-current="page"':'' ?>><?= e($label) ?></a></li>
<?php endforeach; ?></ul></div></nav>
<div class="page-wrapper"><main class="<?= !empty($isLanding)?'landing-main':'container-xl py-4' ?>" id="main-content">
<?php if ($navUser): ?><div class="page-pretitle mb-2"><?= e(ucfirst($navUser['role'])) ?> workspace</div><?php endif; ?>
<?php if (isset($_SESSION['flash'])): [$message,$kind]=$_SESSION['flash'];unset($_SESSION['flash']); ?><div role="alert" class="alert alert-<?= e($kind) ?>"><?= e($message) ?></div><?php endif; ?>
