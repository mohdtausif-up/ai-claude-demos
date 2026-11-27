<section class="container mk-section narrow">
  <h1>My saved BizPages</h1>
  <?php if (!$visitor): ?>
    <p class="muted">Sign in on any business page (the “Save” button) to keep a list of your favourite places.</p>
    <p><a class="btn" href="/directory">Browse the directory</a></p>
  <?php else: ?>
    <p class="muted small">Signed in as <?= e($visitor['display_name']) ?>.</p>
    <?php if (!$rows): ?><p>Nothing saved yet — tap “Save” on a business page.</p><?php endif; ?>
    <div class="dir-grid">
      <?php foreach ($rows as $s): ?>
        <a class="dir-card" href="/<?= e($s['slug']) ?>?src=saved"><span class="dir-body"><strong><?= e($s['name']) ?></strong>
          <span class="muted small"><?= e($s['category']) ?><?= $s['city'] ? ' · ' . e($s['city']) : '' ?></span><span class="small"><?= e($s['tagline']) ?></span></span></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
