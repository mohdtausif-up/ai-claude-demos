<?php /** @var array $site, $enabled, $reward, $requireSignIn, $prefill, $signInUrl */ ?>
<article class="growth-page" data-growth="refer" data-slug="<?= e($site['slug']) ?>">
  <h1><?= e($site['name']) ?></h1>
  <?php if (!$enabled): ?>
    <p class="muted">This offer is not available right now.</p>
  <?php else: ?>
    <p class="lead">Share your code with a friend. When they use it, they get: <strong><?= e($reward) ?></strong></p>

    <section class="growth-card">
      <h2>Your share code</h2>
      <p class="muted">Get a code to share on WhatsApp or with friends in person.</p>
      <button type="button" class="btn btn-primary" data-ref-get>Get my code</button>
      <p data-ref-result aria-live="polite"></p>
    </section>

    <section class="growth-card">
      <h2>Have a friend's code?</h2>
      <form data-ref-redeem>
        <label>Code <input name="code" value="<?= e($prefill) ?>" maxlength="12" autocomplete="off" required></label>
        <button class="btn btn-primary">Use code</button>
      </form>
      <?php if ($requireSignIn): ?><p class="fine">You need to sign in with Google to use a code. <a href="<?= e($signInUrl) ?>">Sign in</a></p><?php endif; ?>
      <p data-ref-status aria-live="polite"></p>
    </section>
  <?php endif; ?>
</article>
<script src="<?= asset('js/growth.js') ?>" defer></script>
