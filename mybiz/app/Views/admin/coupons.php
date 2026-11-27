<h1>Coupons & trial codes</h1>
<p class="muted">Types: <strong>percent</strong> / <strong>fixed</strong> discount on the first payment, or <strong>trial</strong> = free days of the plan with no card (e.g. <code>LAUNCH30</code>).</p>
<?php $rows = $coupons; $rows[] = ['id' => 'new', 'code' => '', 'type' => 'trial', 'value' => 30, 'plan_id' => null, 'max_redemptions' => null, 'redemptions' => 0, 'expires_at' => null, 'is_active' => 1, 'note' => '']; ?>
<?php foreach ($rows as $c): $new = $c['id'] === 'new'; ?>
  <form method="post" action="/admin/coupons/<?= e($c['id']) ?>" class="panel">
    <?= csrf_field() ?>
    <div class="collection-head">
      <h2><?= $new ? 'New code' : '<code>' . e($c['code']) . '</code>' ?></h2>
      <?php if (!$new): ?><span class="muted small"><?= (int)$c['redemptions'] ?> used<?= $c['max_redemptions'] ? ' of ' . (int)$c['max_redemptions'] : '' ?></span><?php endif; ?>
    </div>
    <div class="grid-2">
      <?php if ($new): ?><label>Code <input name="code" required maxlength="40" pattern="[A-Za-z0-9_-]{3,40}" placeholder="LAUNCH30"></label><?php endif; ?>
      <label>Type <select name="type"><?php foreach (['percent' => 'Percent off', 'fixed' => 'Fixed amount off', 'trial' => 'Free trial (days)'] as $k => $l): ?><option value="<?= $k ?>" <?= $c['type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      <label>Value <input type="number" step="0.01" min="0.01" name="value" value="<?= e($c['value']) ?>" required></label>
      <label>Plan <select name="plan_id"><option value="">Any paid plan</option><?php foreach ($plans as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$c['plan_id'] === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></label>
      <label>Max redemptions (blank = unlimited) <input type="number" min="1" name="max_redemptions" value="<?= e($c['max_redemptions']) ?>"></label>
      <label>Expires (UTC) <input type="datetime-local" name="expires_at" value="<?= e($c['expires_at'] ? str_replace(' ', 'T', substr($c['expires_at'], 0, 16)) : '') ?>"></label>
      <label>Note <input name="note" maxlength="255" value="<?= e($c['note']) ?>"></label>
    </div>
    <div class="form-actions">
      <label class="check-inline"><input type="checkbox" name="is_active" value="1" <?= $c['is_active'] ? 'checked' : '' ?>> Active</label>
      <button class="btn btn-primary"><?= $new ? 'Create' : 'Save' ?></button>
    </div>
  </form>
<?php endforeach; ?>
