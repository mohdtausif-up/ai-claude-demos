<section class="container auth-box">
  <h1>Sign in to BizPage</h1>
  <p class="muted">New here? Signing in creates your free account.</p>
  <?php if (!empty($error)): ?><div class="alert alert-err"><?= e($error) ?></div><?php endif; ?>

  <?php if ($google): ?>
    <a class="btn btn-google btn-block" href="/auth/google">
      <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
      Continue with Google
    </a>
  <?php elseif (empty($socials)): ?>
    <div class="alert">Google sign-in is not configured. Set <code>GOOGLE_CLIENT_ID</code> and <code>GOOGLE_CLIENT_SECRET</code> in <code>.env</code>.</div>
  <?php endif; ?>

  <?php foreach (($socials ?? []) as $p): ?>
    <a class="btn btn-block btn-social btn-<?= e($p) ?>" href="/auth/social/<?= e($p) ?>">Continue with <?= e($social_names[$p] ?? ucfirst($p)) ?></a>
  <?php endforeach; ?>

  <?php if ($dev): ?>
    <form class="dev-login" method="post" action="/auth/dev">
      <?= csrf_field() ?>
      <p class="small muted"><strong>Local development only:</strong> sign in as any email without Google.</p>
      <label>Email <input type="email" name="email" required placeholder="owner@example.com"></label>
      <button class="btn btn-block">Dev sign in</button>
    </form>
  <?php endif; ?>
  <p class="small muted">By continuing you agree to our <a href="/legal/terms">Terms</a> and <a href="/legal/privacy">Privacy Policy</a>.</p>
</section>
