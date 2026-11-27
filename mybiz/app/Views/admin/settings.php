<h1>Settings</h1>
<form method="post" action="/admin/settings" class="panel">
  <?= csrf_field() ?>
  <h2>Reserved links</h2>
  <p class="small muted">Built-in (always reserved): <?= e(implode(', ', $builtinReserved)) ?></p>
  <label>Additional reserved slugs (comma or space separated)
    <textarea name="reserved_slugs" rows="3"><?= e(implode(', ', (array)($settings['reserved_slugs'] ?? []))) ?></textarea>
  </label>
  <h2>Maintenance</h2>
  <label class="check-inline"><input type="checkbox" name="maintenance" value="1" <?= !empty($settings['maintenance']) ? 'checked' : '' ?>> Maintenance mode (public pages show a maintenance notice)</label>
  <div class="form-actions"><button class="btn btn-primary">Save settings</button></div>
</form>

<form method="post" action="/admin/settings" class="panel" id="infra">
  <?= csrf_field() ?>
  <input type="hidden" name="section" value="infra">
  <h2>Uploads</h2>
  <p class="small muted">Blank means “use the environment value”. Effective value and source are shown next to each field.</p>
  <label>Maximum upload size (MB, 1–50)
    <input name="upload_max_mb" inputmode="numeric" value="<?= e($infra['upload_max_mb']['value']) ?>" placeholder="<?= e(env('UPLOAD_MAX_MB', '5')) ?>">
    <span class="fine">Source: <?= e($infra['upload_max_mb']['source']) ?></span>
  </label>

  <h2>Email (SMTP)</h2>
  <p class="small muted">When no SMTP host is set, mails are written to <code>storage/logs/mail.log</code>.</p>
  <div class="grid-2">
    <label>SMTP host <input name="smtp_host" maxlength="190" value="<?= e($infra['smtp_host']['value']) ?>" autocomplete="off">
      <span class="fine">Source: <?= e($infra['smtp_host']['source']) ?></span></label>
    <label>SMTP port <input name="smtp_port" inputmode="numeric" maxlength="5" value="<?= e($infra['smtp_port']['value']) ?>" placeholder="587">
      <span class="fine">Source: <?= e($infra['smtp_port']['source']) ?></span></label>
    <label>SMTP user <input name="smtp_user" maxlength="190" value="<?= e($infra['smtp_user']['value']) ?>" autocomplete="off">
      <span class="fine">Source: <?= e($infra['smtp_user']['source']) ?></span></label>
    <label>From address <input name="smtp_from" type="email" maxlength="190" value="<?= e($infra['smtp_from']['value']) ?>" placeholder="no-reply@example.com">
      <span class="fine">Source: <?= e($infra['smtp_from']['source']) ?></span></label>
    <label>SMTP password <input name="smtp_pw" type="password" maxlength="500" autocomplete="new-password" placeholder="<?= $infra['smtp_password']['masked'] !== '' ? 'Saved: ' . e($infra['smtp_password']['masked']) . ' — leave blank to keep' : 'Not set' ?>">
      <span class="fine">Source: <?= e($infra['smtp_password']['source']) ?> · stored encrypted</span></label>
  </div>
  <label class="check-inline"><input type="checkbox" name="clear_smtp_password" value="1"> Remove the saved SMTP password (use the environment value)</label>

  <h2>Google sign-in (owners)</h2>
  <div class="grid-2">
    <label>Google client ID <input name="google_client_id" maxlength="200" value="<?= e($infra['google_client_id']['value']) ?>" autocomplete="off">
      <span class="fine">Source: <?= e($infra['google_client_id']['source']) ?></span></label>
    <label>Google client secret <input name="google_secret" type="password" maxlength="500" autocomplete="new-password" placeholder="<?= $infra['google_client_secret']['masked'] !== '' ? 'Saved: ' . e($infra['google_client_secret']['masked']) . ' — leave blank to keep' : 'Not set' ?>">
      <span class="fine">Source: <?= e($infra['google_client_secret']['source']) ?> · stored encrypted</span></label>
  </div>
  <label class="check-inline"><input type="checkbox" name="clear_google_client_secret" value="1"> Remove the saved client secret (use the environment value)</label>
  <p class="fine">The redirect URI is set with <code>GOOGLE_REDIRECT_URI</code> in the environment.</p>

  <div class="form-actions"><button class="btn btn-primary">Save email, sign-in &amp; upload settings</button></div>
</form>

<form method="post" action="/admin/settings" class="panel">
  <?= csrf_field() ?>
  <h2>Page cache</h2>
  <p class="small muted">Pages are cached for 60 seconds and invalidated on every save.</p>
  <button class="btn" name="action" value="flush_cache">Clear all cached pages</button>
</form>
<section class="panel">
  <h2>Environment summary</h2>
  <p class="small muted">Secrets are never shown in full. Changing <code>APP_KEY</code> makes saved secrets unreadable; re-enter them after rotating it.</p>
  <table class="tbl small"><?php foreach ($env as $k => $v): ?><tr><th><?= e($k) ?></th><td><?= e($v) ?></td></tr><?php endforeach; ?></table>
</section>
