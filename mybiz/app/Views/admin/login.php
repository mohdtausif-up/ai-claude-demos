<div class="admin-login">
  <a class="logo" href="/"><span class="logo-mark">⚡</span> BizPage <small>Admin</small></a>
  <h1 style="margin-top:16px">Admin sign in</h1>
  <?php if (!empty($error)): ?><div class="alert alert-err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="/admin/login" style="text-align:left">
    <?= csrf_field() ?>
    <label>Email <input type="email" name="email" required autocomplete="username" autofocus></label>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <label>2FA code (if enabled) <input name="totp" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code"></label>
    <button class="btn btn-primary btn-block">Sign in</button>
  </form>
  <p class="small muted">Business owners sign in with Google at <a href="/login">/login</a>.</p>
</div>
