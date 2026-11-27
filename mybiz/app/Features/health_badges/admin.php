<?php
/** @var array $site */
use App\Services\CatModules;
use App\Services\Sites;
$chosen = CatModules::cleanBadges(Sites::featureConfig($site, 'health_badges')['badges'] ?? []);
?>
<script src="/assets/js/cat-admin.js" defer></script>
<form class="panel" data-cat-config="health_badges" data-site-id="<?= (int)$site['id'] ?>">
  <h2>Health &amp; safety badges</h2>
  <p class="muted small">Tick only what is true for your business. BizPage shows these as your own statements and does not verify them.</p>
  <div class="grid-2">
    <?php foreach (CatModules::HEALTH_BADGES as $key => $label): ?>
      <label class="check"><input type="checkbox" name="badges[]" value="<?= e($key) ?>" <?= in_array($key, $chosen, true) ? 'checked' : '' ?>> <?= e($label) ?></label>
    <?php endforeach; ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save badges</button><span class="form-msg" role="status"></span></div>
</form>
