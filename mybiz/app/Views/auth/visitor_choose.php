<section class="container auth-box">
  <h1>Sign in to leave a review</h1>
  <p class="muted">Choose how you want to appear. Signing in does not create an owner account.</p>

  <?php if ($google): ?>
    <a class="btn btn-block" href="/auth/visitor/start?slug=<?= e(rawurlencode($slug)) ?>&amp;via=google">Continue with Google</a>
  <?php endif; ?>

  <?php foreach ($social as $p): ?>
    <a class="btn btn-block btn-social btn-<?= e($p) ?>" href="/auth/visitor/social/<?= e($p) ?>?slug=<?= e(rawurlencode($slug)) ?>">Continue with <?= e($names[$p] ?? ucfirst($p)) ?></a>
  <?php endforeach; ?>

  <?php if ($dev): ?>
    <a class="btn btn-ghost btn-block" href="/auth/visitor/start?slug=<?= e(rawurlencode($slug)) ?>&amp;via=dev">Local development sign-in</a>
  <?php endif; ?>
  <p class="small muted"><a href="/<?= e(rawurlencode($slug)) ?>">Back to the page</a></p>
</section>
