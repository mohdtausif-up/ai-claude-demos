<h1>Plans</h1>
<p class="muted">Everything on the public <a href="/plans" target="_blank">Plans page</a> is generated from this configuration. Plan limits keys: <code>sites</code>, <code>storage_mb</code>, <code>slug_change_days</code> (0 = anytime), <code>premium_design</code>. Use <code>-1</code> for unlimited.</p>
<?php foreach ($plans as $p): ?>
  <form method="post" action="/admin/plans/<?= (int)$p['id'] ?>" class="panel" id="p<?= (int)$p['id'] ?>">
    <?= csrf_field() ?>
    <div class="collection-head"><h2><?= e($p['name']) ?> <code><?= e($p['key']) ?></code></h2><?php if ($p['is_default']): ?><span class="pill pill-active">default plan</span><?php endif; ?></div>
    <div class="grid-2">
      <label>Name <input name="name" value="<?= e($p['name']) ?>"></label>
      <label>Tagline <input name="tagline" value="<?= e($p['tagline']) ?>"></label>
      <label>Price / month <input type="number" step="0.01" min="0" name="price_monthly" value="<?= e($p['price_monthly']) ?>"></label>
      <label>Price / year <input type="number" step="0.01" min="0" name="price_yearly" value="<?= e($p['price_yearly']) ?>"></label>
      <label>Currency <input name="currency" maxlength="3" value="<?= e($p['currency']) ?>"></label>
      <label>Trial days <input type="number" min="0" name="trial_days" value="<?= (int)$p['trial_days'] ?>"></label>
      <label>Sort <input type="number" name="sort" value="<?= (int)$p['sort'] ?>"></label>
      <label>Plan limits (JSON) <input name="limits" class="json-input" value="<?= e($p['limits']) ?>"></label>
    </div>
    <div class="inline-checks">
      <label class="check-inline"><input type="checkbox" name="is_public" value="1" <?= $p['is_public'] ? 'checked' : '' ?>> Visible on Plans page</label>
      <label class="check-inline"><input type="checkbox" name="is_highlighted" value="1" <?= $p['is_highlighted'] ? 'checked' : '' ?>> Highlight</label>
    </div>
    <h3>Features in this plan</h3>
    <div class="table-wrap">
      <table class="tbl small">
        <thead><tr><th>Feature</th><th>Included</th><th>Limits (JSON — blank = feature defaults)</th></tr></thead>
        <?php foreach ($features as $f): $row = $pf[$p['id']][$f['id']] ?? null; ?>
          <tr>
            <td><?= e($f['name']) ?><?= $f['is_core'] ? ' <span class="pill">core</span>' : '' ?><?= !$f['is_active'] ? ' <span class="pill pill-suspended">globally off</span>' : '' ?></td>
            <td><input type="checkbox" name="pf[<?= (int)$f['id'] ?>][included]" value="1" <?= ($row && $row['is_included']) || $f['is_core'] ? 'checked' : '' ?> aria-label="Include <?= e($f['name']) ?>"></td>
            <td><input name="pf[<?= (int)$f['id'] ?>][limits]" class="json-input" value="<?= e($row['limits'] ?? '') ?>" placeholder="<?= e($f['default_limits']) ?>" aria-label="<?= e($f['name']) ?> limits"></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <button class="btn btn-primary">Save plan</button>
  </form>
<?php endforeach; ?>
