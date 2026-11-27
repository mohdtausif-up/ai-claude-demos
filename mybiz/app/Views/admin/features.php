<p><a class="btn btn-sm" href="/admin/features/new">+ New feature</a></p>
<h1>Feature registry</h1>
<p class="muted">Each feature is a module in <code>app/Features/{key}</code>. Here you control whether it's active globally, its default tier, default limits and which categories it applies to. Per-plan inclusion is set under <a href="/admin/plans">Plans</a>. Limits use <code>-1</code> for unlimited.</p>
<?php foreach ($features as $f): $cats = (array)jdecode($f['categories'], []); ?>
  <form method="post" action="/admin/features/<?= (int)$f['id'] ?>" class="panel" id="f<?= (int)$f['id'] ?>">
    <?= csrf_field() ?>
    <div class="collection-head">
      <h2><?= e($f['name']) ?> <code><?= e($f['key']) ?></code></h2>
      <span class="pill"><?= e($f['kind']) ?></span>
      <?php if ($f['is_core']): ?><span class="pill pill-active">core</span><?php endif; ?>
      <span class="muted small"><?= (int)($usage[$f['id']] ?? 0) ?> overrides</span>
    </div>
    <div class="grid-2">
      <label>Name <input name="name" value="<?= e($f['name']) ?>" maxlength="100"></label>
      <label>Default tier
        <select name="default_tier"><?php foreach (['free', 'premium', 'business'] as $t): ?><option <?= $f['default_tier'] === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
      </label>
      <label>Description <input name="description" value="<?= e($f['description']) ?>" maxlength="255"></label>
      <label>Default limits (JSON) <input name="default_limits" class="json-input" value="<?= e($f['default_limits']) ?>"></label>
    </div>
    <fieldset class="tag-field"><legend>Applicable categories (none = all)</legend>
      <?php foreach ($categories as $c): ?><label class="check-inline"><input type="checkbox" name="categories[]" value="<?= e($c['key']) ?>" <?= in_array($c['key'], $cats, true) ? 'checked' : '' ?>> <?= e($c['name']) ?></label><?php endforeach; ?>
    </fieldset>
    <div class="form-actions">
      <label class="check-inline"><input type="checkbox" name="is_active" value="1" <?= $f['is_active'] ? 'checked' : '' ?> <?= $f['is_core'] ? 'disabled' : '' ?>> Active globally</label>
      <button class="btn btn-primary">Save</button>
    </div>
  </form>
<?php endforeach; ?>
