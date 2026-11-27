<?php
/** @var array $site @var array $c @var array $sections @var bool $preview */
$tokens = '';
foreach ((array)($c['theme']['tokens'] ?? []) as $k => $v) {
    if (preg_match('/^--[a-z0-9-]+$/', (string)$k)) {
        $tokens .= $k . ':' . str_replace(['<', '>', '{', '}', ';'], '', (string)$v) . ';';
    }
}
$socialIcons = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'linkedin' => 'LinkedIn', 'website' => 'Website'];

$U = fn(string $k) => \App\Services\Translator::ui($k, $lang);
$langUrl = fn(string $l) => $baseUrl . ($l === $defaultLang ? '' : '?lang=' . $l);
$canonical = $lang !== $defaultLang ? $langUrl($lang) : $url;
$assetBase = $onDomain ? '' : '/' . $site['slug'];
?><!doctype html>
<html lang="<?= e($lang) ?>"<?= $rtl ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($canonical) ?>">
<?php if ($languages): ?>
<link rel="alternate" hreflang="<?= e($defaultLang) ?>" href="<?= e($langUrl($defaultLang)) ?>">
<?php foreach ($languages as $l): ?><link rel="alternate" hreflang="<?= e($l) ?>" href="<?= e($langUrl($l)) ?>">
<?php endforeach; ?><link rel="alternate" hreflang="x-default" href="<?= e($url) ?>">
<?php endif; ?>
<?php if ($pwa): ?><link rel="manifest" href="<?= e($assetBase) ?>/manifest.webmanifest"><link rel="apple-touch-icon" href="<?= e($assetBase) ?>/icon-180.png"><meta name="apple-mobile-web-app-capable" content="yes"><?php endif; ?>
<?php if ($preview): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>">
<?php if ($ogImage): ?><meta property="og:image" content="<?= e($ogImage) ?>"><?php endif; ?>
<meta name="twitter:card" content="<?= $ogImage ? 'summary_large_image' : 'summary' ?>">
<meta name="theme-color" content="<?= e($c['theme']['tokens']['--primary'] ?? '#0b6bcb') ?>">
<?php if ($logo): ?><link rel="icon" href="<?= e($logo) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= asset('css/site.css') ?>">
<link rel="stylesheet" href="<?= asset('css/cat-modules.css') ?>">
<link rel="stylesheet" href="<?= asset('css/templates/' . $templateKey . '.css') ?>">
<style>:root{<?= $tokens ?>}</style>
<?php if ($cover): ?><link rel="preload" as="image" href="<?= e($cover) ?>"><?php endif; ?>
<script type="application/ld+json"><?= $jsonLd ?></script>
<?php foreach ($extraLd as $ld): ?><script type="application/ld+json"><?= $ld ?></script><?php endforeach; ?>
<script src="<?= asset('js/site.js') ?>" defer></script>
<script src="<?= asset('js/cat-modules.js') ?>" defer></script>
<script src="<?= asset('js/cat-forms.js') ?>" defer></script>
</head>
<body class="tpl-<?= e($templateKey) ?> hero-<?= e($hero) ?> btn-<?= e($buttons) ?><?= $isDark ? ' theme-dark' : '' ?>"<?= $tags ? ' data-tags="' . e(jencode($tags)) . '"' : '' ?> data-slug="<?= e($site['slug']) ?>" data-preview="<?= $preview ? '1' : '0' ?>" data-visitor-login="<?= e($visitorLogin) ?>"<?= $pwa ? ' data-pwa="1"' : '' ?>>
<?php if ($preview): ?>
  <div class="preview-bar">Preview — <?= $site['status'] === 'published' ? 'live page' : 'not published yet' ?></div>
<?php endif; ?>
<a class="skip" href="#main">Skip to content</a>
<?php foreach ($top as $t): ?><?= $t ?><?php endforeach; ?>

<header class="topbar">
  <div class="wrap topbar-inner">
    <a class="brand" href="#top">
      <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" width="36" height="36"><?php endif; ?>
      <span><?= e($site['name']) ?></span>
    </a>
    <?php if ($sections): ?>
      <nav class="anchors" aria-label="Sections">
        <?php if (!empty($site['description'])): ?><a href="#about"><?= e($U('about')) ?></a><?php endif; ?>
        <?php foreach ($sections as $s): ?><a href="#<?= e($s['key']) ?>"><?= e($s['label']) ?></a><?php endforeach; ?>
      </nav>
    <?php endif; ?>
    <?php if ($languages): ?>
      <label class="lang-switch"><span class="sr-only"><?= e($U('language')) ?></span>
        <select data-lang-switch aria-label="<?= e($U('language')) ?>">
          <?php foreach (array_merge([$defaultLang], $languages) as $l): ?>
            <option value="<?= e($langUrl($l)) ?>" <?= $l === $lang ? 'selected' : '' ?>><?= e(\App\Services\Translator::LANGUAGES[$l]) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
  </div>
</header>

<main id="main">
  <section class="hero" id="top">
    <?php if ($cover): ?><div class="hero-media"><img src="<?= e($cover) ?>"<?= $coverSrcset ? ' srcset="' . e($coverSrcset) . '" sizes="100vw"' : '' ?> alt="" fetchpriority="high"></div><?php endif; ?>
    <div class="wrap hero-inner">
      <?php if ($logo): ?><img class="hero-logo" src="<?= e($logo) ?>" alt="<?= e($site['name']) ?> logo" width="96" height="96"><?php endif; ?>
      <div class="hero-text">
        <h1><?= e($site['name']) ?></h1>
        <?php if ($site['tagline']): ?><p class="tagline"><?= e($site['tagline']) ?></p><?php endif; ?>
        <?php if ($liveStatus): ?><p class="live-badge live-<?= e($liveStatus['style']) ?>" role="status"><span class="dot"></span><?= e($liveStatus['text']) ?></p><?php endif; ?>
        <div class="hero-meta">
          <?php if ($hoursStatus): ?>
            <a href="#hours" class="open-badge <?= $hoursStatus['open'] ? ($hoursStatus['closing_soon'] ? 'is-soon' : 'is-open') : 'is-closed' ?>"><span class="dot"></span><?= e($hoursStatus['label']) ?></a>
          <?php endif; ?>
          <?php if ($likesOn): ?><?= like_btn('page', 0, $pageLikes) ?><?php endif; ?>
          <button type="button" class="btn-sm" data-share data-url="<?= e($url) ?>" data-title="<?= e($site['name']) ?>"><?= icon('share') ?> <?= e($U('share')) ?></button>
          <?php if ($followOn): ?><button type="button" class="btn-sm" data-follow><?= icon('mail') ?> <?= e($U('follow')) ?></button><?php endif; ?>
          <?php if ($saveOn): ?><button type="button" class="btn-sm" data-save aria-pressed="false" data-label-saved="<?= e($U('saved')) ?>"><?= icon('heart') ?> <span><?= e($U('save')) ?></span></button><?php endif; ?>
        </div>
        <?php if ($social): ?>
          <ul class="social">
            <?php foreach ($socialIcons as $k => $name): if (empty($social[$k])) continue; ?>
              <li><a href="<?= e($social[$k]) ?>" target="_blank" rel="noopener me" aria-label="<?= e($name) ?>"><?= icon($k) ?></a></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <?php if (!empty($site['description'])): ?>
    <section class="sec sec-about" id="about">
      <div class="wrap narrow">
        <h2 class="sec-title"><?= e($U('about')) ?><?= $site['established_year'] ? ' <small>· ' . e($U('since')) . ' ' . (int)$site['established_year'] . '</small>' : '' ?></h2>
        <div class="about-text"><?= nl2br(e($site['description'])) ?></div>
        <?php if (!empty($social['google_review'])): ?>
          <p><a class="btn" href="<?= e($social['google_review']) ?>" target="_blank" rel="noopener"><?= icon('star') ?> <?= e($U('review_google')) ?></a></p>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php foreach ($sections as $s): ?><?= $s['html'] ?><?php endforeach; ?>
</main>

<footer class="footer">
  <div class="wrap">
    <p><strong><?= e($site['name']) ?></strong></p>
    <p class="footer-links">
      <button type="button" class="link" data-share data-url="<?= e($url) ?>" data-title="<?= e($site['name']) ?>"><?= e($U('share_page')) ?></button>
      · <button type="button" class="link" data-report><?= e($U('report')) ?></button>
      · <a href="<?= e(app_url('/directory')) ?>">BizPage directory</a>
    </p>
    <?php if ($branding): ?>
      <p class="powered"><a href="<?= e(app_url('/')) ?>?ref=badge" target="_blank" rel="noopener">⚡ <?= e($U('powered')) ?></a></p>
    <?php endif; ?>
  </div>
</footer>

<?php if ($fab): ?>
  <div class="fab" role="group" aria-label="Quick actions">
    <?php foreach ($fab as [$type, $href, $text, $ico]): ?>
      <a class="fab-btn fab-<?= e($type) ?>" href="<?= e($href) ?>" data-track="<?= e($type) ?>" <?= $type !== 'call' ? 'target="_blank" rel="noopener"' : '' ?>><?= icon($ico) ?><span><?= e($text) ?></span></a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($followOn): ?>
<dialog class="dlg" id="follow-dlg" aria-labelledby="follow-title">
  <form class="dlg-body" data-follow-form>
    <h2 id="follow-title"><?= e($U('follow')) ?> <?= e($site['name']) ?></h2>
    <p class="fine">Get an email when we post new offers and events. Unsubscribe anytime.</p>
    <label>Name <input name="name" maxlength="100" autocomplete="name"></label>
    <label>Email <input type="email" name="email" required autocomplete="email"></label>
    <label class="hp" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
    <p class="form-msg" role="status"></p>
    <div class="dlg-actions"><button type="button" class="btn" data-close>Cancel</button><button class="btn btn-primary" type="submit"><?= e($U('follow')) ?></button></div>
  </form>
</dialog>
<?php endif; ?>
<dialog class="dlg" id="share-dlg" aria-labelledby="share-title">
  <form method="dialog" class="dlg-body">
    <h2 id="share-title">Share</h2>
    <div class="share-grid">
      <a data-share-to="whatsapp" target="_blank" rel="noopener">WhatsApp</a>
      <a data-share-to="facebook" target="_blank" rel="noopener">Facebook</a>
      <a data-share-to="x" target="_blank" rel="noopener">X</a>
      <button type="button" data-copy>Copy link</button>
    </div>
    <button class="btn" value="close">Close</button>
  </form>
</dialog>

<dialog class="dlg" id="report-dlg" aria-labelledby="report-title">
  <form class="dlg-body" data-report-form>
    <h2 id="report-title">Report this page</h2>
    <label>Reason
      <select name="reason" required>
        <option value="">Choose…</option>
        <option value="scam">Scam or fraud</option>
        <option value="impersonation">Impersonating a business</option>
        <option value="offensive">Offensive content</option>
        <option value="spam">Spam</option>
        <option value="illegal">Illegal content</option>
        <option value="other">Other</option>
      </select>
    </label>
    <label>Details (optional) <textarea name="details" rows="3" maxlength="2000"></textarea></label>
    <p class="form-msg" role="status"></p>
    <div class="dlg-actions"><button type="button" class="btn" data-close>Cancel</button><button class="btn btn-primary" type="submit">Send report</button></div>
  </form>
</dialog>

<?php if ($tags): ?>
  <div class="consent" data-consent hidden role="dialog" aria-label="Cookie consent">
    <p>We use cookies to measure visits and improve our ads. <a href="/legal/privacy" target="_blank">Learn more</a></p>
    <div class="dlg-actions"><button type="button" class="btn-sm" data-consent-no>Decline</button><button type="button" class="btn-sm btn-primary" data-consent-yes>Accept</button></div>
  </div>
<?php endif; ?>
<dialog class="dlg lightbox" id="lightbox"><form method="dialog"><button class="lb-close" aria-label="Close">✕</button></form><img alt=""><p class="lb-cap"></p></dialog>
</body>
</html>
