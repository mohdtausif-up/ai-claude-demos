<?php
$nav = [
    '/admin' => 'Dashboard', '/admin/users' => 'Users', '/admin/sites' => 'Sites', '/admin/features' => 'Feature registry',
    '/admin/plans' => 'Plans', '/admin/billing' => 'Billing', '/admin/coupons' => 'Coupons', '/admin/flags' => 'Feature flags',
    '/admin/catalog/categories' => 'Categories', '/admin/catalog/templates' => 'Templates',
    '/admin/catalog/themes' => 'Themes', '/admin/reports' => 'Moderation', '/admin/abuse' => 'Abuse detection',
    '/admin/support' => 'Support desk', '/admin/help' => 'Help centre', '/admin/audit' => 'Audit log',
    '/admin/analytics' => 'Platform analytics', '/admin/broadcasts' => 'Broadcasts', '/admin/admins' => 'Admin team',
    '/admin/backups' => 'Backups & export', '/admin/settings' => 'Settings', '/admin/admins/me' => 'My account & 2FA',
    '/admin/sponsorships' => 'Sponsored listings', '/admin/marketplace' => 'Marketplace', '/admin/contact-requests' => 'Contact requests',
];
// A09: only show areas the signed-in role can open.
$role = $admin['role'] ?? '';
$nav = array_filter($nav, fn($label, $href) => $href === '/admin/admins/me' || \App\Services\AdminAcl::can($role, \App\Services\AdminAcl::areaForPath($href) . '.read'), ARRAY_FILTER_USE_BOTH);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$flash = \App\Core\Session::flash('admin');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title ?? 'Admin') ?> · BizPage Admin</title>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="admin">
<aside class="admin-side">
  <a class="logo" href="/admin"><span class="logo-mark">⚡</span> BizPage <small>Admin</small></a>
  <nav>
    <?php foreach ($nav as $href => $label): ?>
      <a href="<?= e($href) ?>" class="<?= ($path === $href || ($href !== '/admin' && str_starts_with((string)$path, $href))) ? 'is-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <form method="post" action="/admin/logout" class="admin-logout"><?= csrf_field() ?>
    <span class="muted small"><?= e($admin['email'] ?? '') ?> · <?= e($admin['role'] ?? '') ?></span>
    <button class="btn-sm btn-ghost">Log out</button>
  </form>
</aside>
<main class="admin-main">
  <?php if ($flash): ?><div class="alert alert-ok"><?= e($flash) ?></div><?php endif; ?>
  <?= $content ?>
</main>
<script src="<?= asset('js/admin.js') ?>" defer></script>
</body>
</html>
