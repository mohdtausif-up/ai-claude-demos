<?php
$premium = !empty($plan['limits']['premium_design']);
$old = $old ?? [];
$err = fn($k) => isset($errors[$k]) ? '<p class="field-err">' . e($errors[$k]) . '</p>' : '';
$catsJson = [];
foreach ($categories as $c) {
    $catsJson[$c['id']] = ['features' => $c['default_features'], 'template' => $c['recommended_template']];
}
?>
<div class="wizard-wrap">
  <h1>Create your page</h1>
  <?php if ($limitReached): ?>
    <div class="alert alert-warn">You've reached the number of sites on your plan. <a href="<?= e(\App\Services\ContactRequests::ctaUrl('', 'sites')) ?>">Contact us</a> to create more.</div>
  <?php endif; ?>
  <?php if (isset($errors['_'])): ?><div class="alert alert-err"><?= e($errors['_']) ?></div><?php endif; ?>

  <ol class="wizard-steps" aria-label="Steps">
    <li class="is-active">Name & link</li><li>Category</li><li>Template</li><li>Colours</li><li>Basics</li><li>Sections</li>
  </ol>

  <form method="post" action="/dashboard/new" class="wizard" data-wizard novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="timezone" data-tz value="<?= e($old['timezone'] ?? 'UTC') ?>">
    <script type="application/json" data-categories><?= str_replace('</', '<\/', jencode($catsJson)) ?></script>

    <fieldset class="step is-active" data-step="1">
      <legend>What's your business called?</legend>
      <label>Business name
        <input name="name" required maxlength="120" value="<?= e($old['name'] ?? '') ?>" data-name autofocus placeholder="e.g. Blue Door Café">
      </label>
      <?= $err('name') ?>
      <label>Your page link
        <span class="slug-input"><span class="slug-prefix"><?= e(parse_url(app_url(), PHP_URL_HOST)) ?>/</span>
          <input name="slug" required maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= e($old['slug'] ?? '') ?>" data-slug autocomplete="off" spellcheck="false"></span>
      </label>
      <p class="slug-status small" data-slug-status aria-live="polite"></p>
      <?= $err('slug') ?>
    </fieldset>

    <fieldset class="step" data-step="2">
      <legend>What kind of business is it?</legend>
      <div class="choice-grid">
        <?php foreach ($categories as $i => $c): ?>
          <label class="choice">
            <input type="radio" name="category_id" value="<?= (int)$c['id'] ?>" required <?= (int)($old['category_id'] ?? 0) === (int)$c['id'] ? 'checked' : '' ?>>
            <span><?= e($c['name']) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <?= $err('category_id') ?>
    </fieldset>

    <fieldset class="step" data-step="3">
      <legend>Pick a layout</legend>
      <p class="muted small">You can switch anytime without losing content.</p>
      <div class="choice-grid tpl-grid">
        <?php foreach ($templates as $i => $t): $locked = $t['tier'] !== 'free' && !$premium; ?>
          <label class="choice tpl-choice<?= $locked ? ' is-locked' : '' ?>" data-template-key="<?= e($t['key']) ?>">
            <input type="radio" name="template_id" value="<?= (int)$t['id'] ?>" <?= $locked ? 'disabled' : '' ?> <?= ((int)($old['template_id'] ?? 0) === (int)$t['id'] || (!isset($old['template_id']) && $i === 0)) ? 'checked' : '' ?>>
            <span class="tpl-thumb tpl-thumb-<?= e($t['key']) ?>" aria-hidden="true"><i></i><b></b><b></b></span>
            <span><strong><?= e($t['name']) ?></strong><?= $locked ? ' ' . icon('lock') : '' ?><small class="d-block muted"><?= e($t['description']) ?></small></span>
          </label>
        <?php endforeach; ?>
      </div>
      <p class="small muted" data-template-hint></p>
      <?= $err('template_id') ?>
    </fieldset>

    <fieldset class="step" data-step="4">
      <legend>Choose your colours</legend>
      <div class="choice-grid theme-grid">
        <?php foreach ($themes as $i => $t): $locked = $t['tier'] !== 'free' && !$premium; $tk = $t['tokens_arr']; ?>
          <label class="choice theme-choice<?= $locked ? ' is-locked' : '' ?>">
            <input type="radio" name="theme_id" value="<?= (int)$t['id'] ?>" <?= $locked ? 'disabled' : '' ?> <?= ((int)($old['theme_id'] ?? 0) === (int)$t['id'] || (!isset($old['theme_id']) && $i === 0)) ? 'checked' : '' ?>>
            <span class="swatch" style="background: <?= e($tk['--bg'] ?? '#fff') ?>; border-color: <?= e($tk['--border'] ?? '#ddd') ?>">
              <i style="background: <?= e($tk['--primary'] ?? '#000') ?>"></i><i style="background: <?= e($tk['--accent'] ?? '#888') ?>"></i><i style="background: <?= e($tk['--text'] ?? '#111') ?>"></i>
            </span>
            <span><?= e($t['name']) ?><?= $locked ? ' ' . icon('lock') . ' <small class="muted">Premium</small>' : '' ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <?= $err('theme_id') ?>
    </fieldset>

    <fieldset class="step" data-step="5">
      <legend>A few basics (optional)</legend>
      <label>Tagline <input name="tagline" maxlength="160" value="<?= e($old['tagline'] ?? '') ?>" placeholder="e.g. Fresh coffee & homemade cakes"></label>
      <label>Short description <textarea name="description" rows="3" maxlength="5000" placeholder="What makes your business special?"><?= e($old['description'] ?? '') ?></textarea></label>
      <div class="grid-2">
        <label>Phone / WhatsApp <input name="phone" maxlength="40" value="<?= e($old['phone'] ?? '') ?>" placeholder="+91 98765 43210" inputmode="tel"></label>
        <label>Email <input type="email" name="email" maxlength="190" value="<?= e($old['email'] ?? '') ?>"></label>
      </div>
      <label>Address <textarea name="address" rows="2" maxlength="500"><?= e($old['address'] ?? '') ?></textarea></label>
      <p class="small muted">Logo and cover image can be added right after this step.</p>
    </fieldset>

    <fieldset class="step" data-step="6">
      <legend>Which sections do you want?</legend>
      <p class="muted small">We've pre-selected the usual ones for your category.</p>
      <div class="feature-checks">
        <?php foreach ($features as $f): $avail = (bool)$f['is_included']; ?>
          <label class="check<?= $avail ? '' : ' is-locked' ?>">
            <input type="checkbox" name="features[]" value="<?= e($f['key']) ?>" <?= $avail ? '' : 'disabled' ?> data-feature="<?= e($f['key']) ?>">
            <span><strong><?= e($f['name']) ?></strong><?= $avail ? '' : ' ' . icon('lock') . ' <small>Premium</small>' ?><small class="d-block muted"><?= e($f['description']) ?></small></span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <div class="wizard-nav">
      <button type="button" class="btn" data-prev hidden>Back</button>
      <button type="button" class="btn btn-primary" data-next>Next</button>
      <button type="submit" class="btn btn-primary" data-submit hidden <?= $limitReached ? 'disabled' : '' ?>>Create my page</button>
    </div>
  </form>
</div>
