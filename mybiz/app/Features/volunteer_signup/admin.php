<?php
/** @var array $site */
use App\Services\Sites;
$cfg = Sites::featureConfig($site, 'volunteer_signup');
?>
<script src="/assets/js/cat-admin.js" defer></script>
<form class="panel" data-cat-config="volunteer_signup" data-site-id="<?= (int)$site['id'] ?>">
  <h2>Volunteer sign-up</h2>
  <label>Intro text <textarea name="intro" rows="2" maxlength="500"><?= e($cfg['intro'] ?? '') ?></textarea></label>
  <label>Button text <input name="button" maxlength="40" value="<?= e($cfg['button'] ?? '') ?>" placeholder="Sign me up"></label>
  <label>Skills volunteers can tick, one per line (max 12)
    <textarea name="skills" rows="4"><?= e(implode("\n", (array)($cfg['skills'] ?? []))) ?></textarea>
  </label>
  <div class="form-actions"><button class="btn btn-primary">Save settings</button><span class="form-msg" role="status"></span></div>
</form>
