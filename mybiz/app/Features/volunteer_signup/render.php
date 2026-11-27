<?php /** @var array $data @var array $site */ ?>
<link rel="stylesheet" href="/assets/css/cat-modules.css">
<?php if ($data['intro'] !== ''): ?><p class="card-text"><?= nl2br(e($data['intro'])) ?></p><?php endif; ?>
<?php ob_start(); ?>
  <label>Name <input name="name" required maxlength="100" autocomplete="name"></label>
  <label>Email <input type="email" name="email" maxlength="190" autocomplete="email"></label>
  <label>Phone <input type="tel" name="phone" maxlength="40" autocomplete="tel"></label>
  <label>When can you help?
    <select name="availability">
      <option value="">Choose one</option>
      <?php foreach ($data['availability'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </label>
  <?php if ($data['skills']): ?>
    <fieldset class="cat-skills"><legend>Skills (optional)</legend>
      <?php foreach ($data['skills'] as $s): ?><label class="check"><input type="checkbox" name="skills[]" value="<?= e($s) ?>"> <?= e($s) ?></label><?php endforeach; ?>
    </fieldset>
  <?php endif; ?>
  <label>Anything else <textarea name="message" maxlength="1000" rows="2"></textarea></label>
<?php $fields = ob_get_clean(); ?>
<?= partial('site/cat_form', ['kind' => 'volunteer_signup', 'slug' => $site['slug'], 'button' => $data['button'], 'interactive' => $data['interactive'], 'fields' => $fields, 'hidden' => []]) ?>
