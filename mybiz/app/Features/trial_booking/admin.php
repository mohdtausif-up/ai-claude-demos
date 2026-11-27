<?php
/** @var array $site */
use App\Services\Sites;
$cfg = Sites::featureConfig($site, 'trial_booking');
?>
<script src="/assets/js/cat-admin.js" defer></script>
<form class="panel" data-cat-config="trial_booking" data-site-id="<?= (int)$site['id'] ?>">
  <h2>Free trial booking</h2>
  <label>Intro text <textarea name="intro" rows="2" maxlength="500"><?= e($cfg['intro'] ?? '') ?></textarea></label>
  <label>Button text <input name="button" maxlength="40" value="<?= e($cfg['button'] ?? '') ?>" placeholder="Book my free trial"></label>
  <p class="muted small">Levels offered: Beginner, Intermediate, Advanced. Requests are capped per month by your plan.</p>
  <div class="form-actions"><button class="btn btn-primary">Save settings</button><span class="form-msg" role="status"></span></div>
</form>
