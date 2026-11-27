<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'BizPage') ?></title>
<meta name="description" content="Create a free single-page website for your business in minutes. Menu, hours, gallery, events, reviews — one link to share everywhere.">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
</head>
<body class="mk">
<header class="mk-header">
  <div class="container mk-header-inner">
    <a class="logo" href="/"><span class="logo-mark">⚡</span> <?= e(t('app.name')) ?></a>
    <nav class="mk-nav">
      <a href="/directory">Directory</a>
      <a href="/plans"><?= e(t('nav.plans')) ?></a>
      <a href="/help">Help</a>
      <?php if (!empty($user)): ?>
        <a class="btn btn-primary btn-sm" href="/dashboard"><?= e(t('nav.dashboard')) ?></a>
      <?php else: ?>
        <a class="btn btn-primary btn-sm" href="/login"><?= e(t('nav.signin')) ?></a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main><?= $content ?></main>
<footer class="mk-footer">
  <div class="container">
    <p>© <?= date('Y') ?> BizPage · <a href="/plans">Plans</a> · <a href="/legal/terms">Terms</a> · <a href="/legal/privacy">Privacy</a> · <a href="/legal/content">Content policy</a></p>
  </div>
</footer>
<script src="<?= asset('js/marketing.js') ?>" defer></script>
</body>
</html>
