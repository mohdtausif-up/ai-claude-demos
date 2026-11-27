<?php
$customOn = ($ent['custom_colors']['status'] ?? '') === 'on';
$custom = $c['settings']['custom_colors'] ?? [];
?>
<div class="panel">
  <h2>Logo & cover</h2>
  <div class="grid-2 gap">
    <div class="image-field" data-image-field="logo_media_id">
      <span class="label">Logo (square works best)</span>
      <div class="image-preview image-preview-round"><?php if ($logoUrl): ?><img src="<?= e($logoUrl) ?>" alt="Logo"><?php else: ?><span>No logo</span><?php endif; ?></div>
      <label class="btn-sm file-btn">Upload logo<input type="file" accept="image/*" hidden data-upload></label>
      <?php if ($logoUrl): ?><button type="button" class="btn-sm btn-ghost" data-clear-image>Remove</button><?php endif; ?>
    </div>
    <div class="image-field" data-image-field="cover_media_id">
      <span class="label">Cover image (wide, 1600×900)</span>
      <div class="image-preview image-preview-wide"><?php if ($coverUrl): ?><img src="<?= e($coverUrl) ?>" alt="Cover"><?php else: ?><span>No cover</span><?php endif; ?></div>
      <label class="btn-sm file-btn">Upload cover<input type="file" accept="image/*" hidden data-upload></label>
      <?php if ($coverUrl): ?><button type="button" class="btn-sm btn-ghost" data-clear-image>Remove</button><?php endif; ?>
    </div>
  </div>
</div>

<form class="panel" data-api-form="design">
  <h2>Template</h2>
  <div class="choice-grid tpl-grid">
    <?php foreach ($templates as $t): $locked = $t['tier'] !== 'free' && !$premiumDesign; ?>
      <label class="choice tpl-choice<?= $locked ? ' is-locked' : '' ?>">
        <input type="radio" name="template_id" value="<?= (int)$t['id'] ?>" <?= (int)$site['template_id'] === (int)$t['id'] ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
        <span class="tpl-thumb tpl-thumb-<?= e($t['key']) ?>" aria-hidden="true"><i></i><b></b><b></b></span>
        <span><strong><?= e($t['name']) ?></strong><?= $locked ? ' ' . icon('lock') : '' ?><small class="d-block muted"><?= e($t['description']) ?></small></span>
      </label>
    <?php endforeach; ?>
  </div>
  <h2>Colour theme</h2>
  <div class="choice-grid theme-grid">
    <?php foreach ($themes as $t): $locked = $t['tier'] !== 'free' && !$premiumDesign; $tk = $t['tokens_arr']; ?>
      <label class="choice theme-choice<?= $locked ? ' is-locked' : '' ?>">
        <input type="radio" name="theme_id" value="<?= (int)$t['id'] ?>" <?= (int)$site['theme_id'] === (int)$t['id'] ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
        <span class="swatch" style="background: <?= e($tk['--bg'] ?? '#fff') ?>; border-color: <?= e($tk['--border'] ?? '#ddd') ?>">
          <i style="background: <?= e($tk['--primary'] ?? '#000') ?>"></i><i style="background: <?= e($tk['--accent'] ?? '#888') ?>"></i><i style="background: <?= e($tk['--text'] ?? '#111') ?>"></i>
        </span>
        <span><?= e($t['name']) ?><?= $locked ? ' ' . icon('lock') . ' <small class="muted">Premium</small>' : '' ?></span>
      </label>
    <?php endforeach; ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save design</button><span class="form-msg" role="status"></span></div>
</form>

<form class="panel" data-api-form="design">
  <h2>Style customiser <?= $styleOn ? '' : icon('lock') ?></h2>
  <?php if ($styleOn): $st = $c['settings']['style'] ?? []; ?>
    <div class="grid-2">
      <label>Fonts
        <select name="style[font]"><?php foreach ($design['font_pairs'] as $k => [$label]): ?><option value="<?= e($k) ?>" <?= ($st['font'] ?? 'theme') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
      </label>
      <label>Corner roundness
        <select name="style[radius]"><?php foreach (['theme' => 'Theme default', 'square' => 'Square', 'soft' => 'Soft', 'round' => 'Round'] as $k => $l): ?><option value="<?= $k ?>" <?= ($st['radius'] ?? 'theme') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      </label>
      <label>Button shape
        <select name="style[buttons]"><?php foreach ($design['buttons'] as $k => $l): ?><option value="<?= $k ?>" <?= ($st['buttons'] ?? 'pill') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      </label>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Save style</button><span class="form-msg" role="status"></span></div>
  <?php else: ?>
    <div class="locked-hint"><?= icon('lock') ?> Pick fonts, corner roundness and button shapes with <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
</form>

<form class="panel" data-api-form="design" data-custom-colors>
  <h2>Custom brand colours <?= $customOn ? '' : icon('lock') ?></h2>
  <?php if ($customOn): ?>
    <p class="muted small">Overrides the theme's main colours. We check contrast so buttons stay readable.</p>
    <div class="grid-2">
      <label>Primary <input type="color" name="custom_colors[--primary]" value="<?= e($custom['--primary'] ?? ($c['theme']['tokens']['--primary'] ?? '#0b6bcb')) ?>"></label>
      <label>Accent <input type="color" name="custom_colors[--accent]" value="<?= e($custom['--accent'] ?? ($c['theme']['tokens']['--accent'] ?? '#00a3a3')) ?>"></label>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Save colours</button><button type="button" class="btn btn-ghost" data-reset-colors>Use theme colours</button><span class="form-msg" role="status"></span></div>
  <?php else: ?>
    <div class="locked-hint"><?= icon('lock') ?> Pick your own brand colours with <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
</form>
