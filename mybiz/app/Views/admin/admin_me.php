<h1>My admin account</h1>
<section class="panel">
  <p><strong><?= e($me['email']) ?></strong> · role <span class="pill"><?= e($me['role']) ?></span></p>
  <h2>Two-factor authentication</h2>
  <?php if ($me['totp_secret']): ?>
    <p>✓ 2FA is enabled. Ask another Super Admin to reset it if you lose your device.</p>
  <?php else: ?>
    <p class="muted small">Add this secret to an authenticator app (Google Authenticator, 1Password, Authy…), then enter the current code.</p>
    <p><code style="font-size:16px;letter-spacing:.1em"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code></p>
    <p class="small muted">Or open on your phone: <code><?= e($uri) ?></code></p>
    <form method="post" action="/admin/admins/me/totp" class="inline-form">
      <?= csrf_field() ?><input type="hidden" name="secret" value="<?= e($secret) ?>">
      <label>6-digit code <input name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" required></label>
      <button class="btn btn-primary">Enable 2FA</button>
    </form>
  <?php endif; ?>
</section>
