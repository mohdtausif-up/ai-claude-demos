<?php use App\Core\Session; ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'Dashboard') ?> · BizPage</title>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
</head>
<body class="dash">
<?php if (Session::get('impersonated_by')): ?>
  <form class="impersonation-bar" method="post" action="/dashboard/stop-impersonating">
    <?= csrf_field() ?>
    Admin view: you are viewing as <strong><?= e($user['email']) ?></strong> (audit-logged).
    <button class="btn-sm">Return to admin</button>
  </form>
<?php endif; ?>
<header class="dash-header">
  <div class="container dash-header-inner">
    <a class="logo" href="/dashboard"><span class="logo-mark">⚡</span> BizPage</a>
    <nav class="dash-nav">
      <a href="/dashboard"><?= e(t('nav.mysites')) ?></a>
      <a href="/dashboard/billing">Plan & billing</a>
      <a href="/dashboard/referrals">Invite & earn</a>
      <a href="/dashboard/designer">Designer</a>
      <a href="/dashboard/support">Support</a>
      <?php $unread = \App\Services\Notify::unreadCount((int)$user['id']); ?>
      <a href="/dashboard/notifications" class="bell" aria-label="Notifications<?= $unread ? " ($unread unread)" : '' ?>">🔔<?php if ($unread): ?><span class="bell-count"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?></a>
      <a href="/dashboard/account" class="user-chip">
        <?php if (!empty($user['avatar_url'])): ?><img src="<?= e($user['avatar_url']) ?>" alt="" width="28" height="28" referrerpolicy="no-referrer"><?php endif; ?>
        <span><?= e($user['name'] ?: $user['email']) ?></span>
      </a>
      <form method="post" action="/logout"><?= csrf_field() ?><button class="btn-sm btn-ghost"><?= e(t('nav.logout')) ?></button></form>
    </nav>
  </div>
</header>
<main class="container dash-main"><?= $content ?></main>
<div class="toast" role="status" aria-live="polite"></div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>
<script type="module" src="<?= asset('js/cms.js') ?>"></script>
</body>
</html>
