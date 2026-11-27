<?php
/** @var string $type @var array $rows @var array $jsonFields */
$blank = ['id' => 'new', 'key' => '', 'name' => '', 'is_active' => 1, 'sort' => count($rows) + 1, 'tier' => 'free', 'description' => '',
    'schema_org_type' => 'LocalBusiness', 'recommended_template' => 'classic'];
foreach ($jsonFields as $f) {
    $blank[$f] = in_array($f, ['default_features', 'default_order'], true) ? '[]' : '{}';
}
$rows[] = $blank;
?>
<h1><?= e($title) ?></h1>
<?php if ($type === 'themes'): ?><p class="muted">Tokens are CSS custom properties: <code>--primary --primary-ink --accent --bg --surface --text --muted --border --radius --font-head --font-body</code>. Text/background contrast must meet WCAG AA (4.5:1).</p><?php endif; ?>
<?php if ($type === 'templates'): ?><p class="muted">A template is a layout stylesheet in <code>public/assets/css/templates/{key}.css</code> plus config (<code>hero</code>: center | split | cover). All templates render all features.</p><?php endif; ?>
<?php if ($type === 'categories'): ?><p class="muted">Categories only relabel and preconfigure — the database schema is the same for all. <code>labels</code> maps feature keys to section titles, e.g. <code>{"catalog": "Menu"}</code>.</p><?php endif; ?>
<?php foreach ($rows as $r): $new = $r['id'] === 'new'; ?>
  <form method="post" enctype="multipart/form-data" action="/admin/catalog/<?= e($type) ?>/<?= e($r['id']) ?>" class="panel">
    <?= csrf_field() ?>
    <div class="collection-head">
      <h2><?= $new ? 'Add new' : e($r['name']) . ' <code>' . e($r['key']) . '</code>' ?></h2>
      <?php if (!$new): ?><span class="muted small"><?= (int)($usage[$r['id']] ?? 0) ?> sites</span><?php endif; ?>
    </div>
    <div class="grid-2">
      <?php if ($new): ?><label>Key <input name="key" required pattern="[a-z0-9_]+"></label><?php endif; ?>
      <label>Name <input name="name" required value="<?= e($r['name']) ?>"></label>
      <label>Sort <input type="number" name="sort" value="<?= (int)$r['sort'] ?>"></label>
      <?php if ($type !== 'categories'): ?>
        <label>Tier <select name="tier"><option value="free" <?= ($r['tier'] ?? '') === 'free' ? 'selected' : '' ?>>Free</option><option value="premium" <?= ($r['tier'] ?? '') === 'premium' ? 'selected' : '' ?>>Premium</option></select></label>
      <?php else: ?>
        <label>schema.org type <input name="schema_org_type" value="<?= e($r['schema_org_type']) ?>"></label>
        <label>Recommended template key <input name="recommended_template" value="<?= e($r['recommended_template']) ?>"></label>
      <?php endif; ?>
      <?php if ($type === 'templates'): ?><label>Description <input name="description" value="<?= e($r['description'] ?? '') ?>"></label>
        <label>Layout stylesheet (.css, max 200 KB) <input type="file" name="css" accept=".css,text/css">
          <span class="fine"><?= $new ? 'Uploaded as public/assets/css/templates/{key}.css' : (is_file(PUBLIC_PATH . '/assets/css/templates/' . $r['key'] . '.css') ? 'Current: ' . e($r['key']) . '.css (upload to replace)' : 'Missing — upload a stylesheet') ?></span></label>
      <?php endif; ?>
    </div>
    <?php foreach ($jsonFields as $f): ?>
      <label><?= e($f) ?> (JSON) <textarea name="<?= e($f) ?>" rows="<?= $f === 'tokens' ? 6 : 2 ?>" class="json-input"><?= e(json_encode(json_decode((string)$r[$f]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></textarea></label>
    <?php endforeach; ?>
    <div class="form-actions">
      <label class="check-inline"><input type="checkbox" name="is_active" value="1" <?= $r['is_active'] ? 'checked' : '' ?>> Active</label>
      <button class="btn btn-primary"><?= $new ? 'Create' : 'Save' ?></button>
    </div>
  </form>
<?php endforeach; ?>
