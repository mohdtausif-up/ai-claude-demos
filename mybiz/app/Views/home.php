<section class="mk-hero">
  <div class="container mk-hero-inner">
    <div>
      <h1>Your business online in <span class="hl">10 minutes</span>.</h1>
      <p class="lead">One beautiful page with your menu or products, hours, photos, events and reviews — and one link to share on WhatsApp, Instagram, QR codes and print.</p>
      <?php if (isset($_GET['deleted'])): ?><p class="alert">Your account was scheduled for deletion. Sign in within 30 days to restore it.</p><?php endif; ?>
      <div class="mk-cta">
        <a class="btn btn-primary btn-lg" href="<?= !empty($user) ? '/dashboard/new' : '/login' ?>"><?= e(t('cta.create')) ?></a>
        <a class="btn btn-lg" href="/plans">See plans</a>
      </div>
      <p class="muted small">Free forever plan · No credit card · Sign in with Google</p>
    </div>
    <div class="phone-mock" aria-hidden="true">
      <div class="pm-cover"></div>
      <div class="pm-logo">☕</div>
      <div class="pm-title">Blue Door Café</div>
      <div class="pm-badge"><span></span> Open now · closes at 10 PM</div>
      <div class="pm-chips"><i>Menu</i><i>Hours</i><i>Gallery</i><i>Reviews</i></div>
      <div class="pm-card"></div><div class="pm-card"></div>
      <div class="pm-fab"><b>Call</b><b class="wa">WhatsApp</b><b>Directions</b></div>
    </div>
  </div>
</section>

<section class="container mk-section">
  <h2>Made for every kind of local business</h2>
  <div class="cat-grid">
    <?php $emoji = ['restaurant' => '🍽️', 'hotel' => '🏨', 'sports' => '⚽', 'store' => '🛒', 'flowers' => '💐', 'salon' => '💇', 'gym' => '🏋️', 'freelancer' => '📷', 'other' => '🏪']; ?>
    <?php foreach ($categories as $c): ?>
      <div class="cat-card"><span><?= $emoji[$c['key']] ?? '🏪' ?></span><?= e($c['name']) ?></div>
    <?php endforeach; ?>
  </div>
</section>

<section class="container mk-section">
  <h2>Everything on one page</h2>
  <div class="feature-grid">
    <div><h3>📋 Menu & catalog</h3><p>Items, prices, photos and tags like veg, new or bestseller. "Order on WhatsApp" in one tap.</p></div>
    <div><h3>🕘 Live opening hours</h3><p>An "Open now" badge that's always right, in your time zone, with holiday hours.</p></div>
    <div><h3>📅 Events that expire themselves</h3><p>Live, upcoming and past — computed automatically. No cleanup needed.</p></div>
    <div><h3>⭐ Reviews you control</h3><p>Collect star ratings, approve the ones that appear, and show them in Google results.</p></div>
    <div><h3>📱 Share everywhere</h3><p>Rich previews on WhatsApp & Facebook, QR codes for your counter, and one memorable link.</p></div>
    <div><h3>📈 See what works</h3><p>Views, visitors and taps on Call, WhatsApp and Directions.</p></div>
  </div>
</section>

<?php if ($demo): ?>
<section class="container mk-section">
  <h2>Live on BizPage</h2>
  <div class="demo-grid">
    <?php foreach ($demo as $d): ?>
      <a class="demo-card" href="/<?= e($d['slug']) ?>"><strong><?= e($d['name']) ?></strong><span class="muted"><?= e($d['category']) ?></span><span><?= e($d['tagline']) ?></span></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="container mk-section mk-final">
  <h2>Ready in minutes. Free to start.</h2>
  <a class="btn btn-primary btn-lg" href="<?= !empty($user) ? '/dashboard/new' : '/login' ?>"><?= e(t('cta.create')) ?></a>
</section>
