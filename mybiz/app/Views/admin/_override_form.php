<?php /** @var string $scope @var int $scopeId @var array $features @var string $back @var string $heading */ ?>
<form method="post" action="/admin/overrides" class="panel">
  <?= csrf_field() ?>
  <input type="hidden" name="scope" value="<?= e($scope) ?>">
  <input type="hidden" name="scope_id" value="<?= (int)$scopeId ?>">
  <input type="hidden" name="back" value="<?= e($back) ?>">
  <h2><?= e($heading) ?></h2>
  <p class="small muted">Overrides beat plan defaults. Site-level beats user-level. Expired overrides revert automatically.</p>
  <div class="grid-2">
    <label>Feature
      <select name="feature_id" required>
        <?php foreach ($features as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['name']) ?> (<?= e($f['default_tier']) ?>)</option><?php endforeach; ?>
      </select>
    </label>
    <label>Access
      <select name="is_enabled"><option value="1">Force ON</option><option value="0">Force OFF</option></select>
    </label>
    <label>Duration
      <select name="days"><option value="0">No expiry</option><option value="7">7 days</option><option value="14">14 days (trial)</option><option value="30">30 days</option><option value="90">90 days</option></select>
    </label>
    <label>…or exact expiry (UTC) <input type="datetime-local" name="expires_at"></label>
    <label>Limits override (JSON, optional) <input name="limits" class="json-input" placeholder='{"items": 100}'></label>
    <label>Note <input name="note" maxlength="255" placeholder="e.g. Launch promo trial"></label>
  </div>
  <button class="btn btn-primary">Save override</button>
</form>
