<?php
/** @var array $site */
use App\Services\Sites;
$cfg = Sites::featureConfig($site, 'donation');
?>
<script src="/assets/js/cat-admin.js" defer></script>
<form class="panel" data-cat-config="donation" data-site-id="<?= (int)$site['id'] ?>">
  <h2>Donation link</h2>
  <p class="muted small">Paste a link to your own donation page (https only). BizPage never handles the money.</p>
  <label>Button label <input name="label" maxlength="40" value="<?= e($cfg['label'] ?? '') ?>" placeholder="Donate"></label>
  <label>Donation page link (https://...) <input name="url" maxlength="500" inputmode="url" value="<?= e($cfg['url'] ?? '') ?>" placeholder="https://"></label>
  <label>Short note (optional) <textarea name="intro" rows="2" maxlength="300"><?= e($cfg['intro'] ?? '') ?></textarea></label>
  <div class="form-actions"><button class="btn btn-primary">Save link</button><span class="form-msg" role="status"></span></div>
</form>
