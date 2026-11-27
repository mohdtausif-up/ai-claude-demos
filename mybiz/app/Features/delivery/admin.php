<?php
use App\Services\Sites;
/** @var array $site */
$cfg = Sites::featureConfig($site, 'delivery');
$apps = (array)($cfg['apps'] ?? []);
?>
<form class="panel" data-feature-config="delivery">
  <h2>Delivery info</h2>
  <label>Areas you deliver to (comma or one per line) <textarea name="areas" rows="2"><?= e($cfg['areas'] ?? '') ?></textarea></label>
  <div class="grid-2">
    <label>Delivery fee (number, 0 = free, or text) <input name="fee" maxlength="40" value="<?= e($cfg['fee'] ?? '') ?>"></label>
    <label>Minimum order <input name="min_order" maxlength="40" value="<?= e($cfg['min_order'] ?? '') ?>"></label>
    <label>Free delivery above <input name="free_above" maxlength="40" value="<?= e($cfg['free_above'] ?? '') ?>"></label>
    <label>Same-day cut-off time (your time zone) <input type="time" name="cutoff" value="<?= e($cfg['cutoff'] ?? '') ?>"></label>
  </div>
  <label>Note (delivery hours, packaging, payment on delivery…) <textarea name="note" rows="2" maxlength="500"><?= e($cfg['note'] ?? '') ?></textarea></label>
  <h3>Delivery-app links</h3>
  <div class="grid-2">
    <?php foreach (['zomato' => 'Zomato', 'swiggy' => 'Swiggy', 'ubereats' => 'Uber Eats', 'doordash' => 'DoorDash', 'other' => 'Other ordering link'] as $k => $l): ?>
      <label><?= e($l) ?> <input type="url" name="apps[<?= $k ?>]" value="<?= e($apps[$k] ?? '') ?>" placeholder="https://"></label>
    <?php endforeach; ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save</button><span class="form-msg" role="status"></span></div>
</form>
