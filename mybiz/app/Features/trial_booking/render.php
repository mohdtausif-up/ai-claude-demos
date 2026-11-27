<?php /** @var array $data @var array $site */ ?>
<link rel="stylesheet" href="/assets/css/cat-modules.css">
<?php if ($data['intro'] !== ''): ?><p class="card-text"><?= nl2br(e($data['intro'])) ?></p><?php endif; ?>
<?php ob_start(); ?>
  <label>Name <input name="name" required maxlength="100" autocomplete="name"></label>
  <label>Email <input type="email" name="email" maxlength="190" autocomplete="email"></label>
  <label>Phone <input type="tel" name="phone" maxlength="40" autocomplete="tel"></label>
  <label>Preferred slot <input name="preferred_slot" maxlength="100" placeholder="e.g. Weekday mornings"></label>
  <label>Level
    <select name="level">
      <option value="">Not sure yet</option>
      <?php foreach ($data['levels'] as $lv): ?><option value="<?= e($lv) ?>"><?= e($lv) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Goals or questions <textarea name="message" maxlength="1000" rows="3"></textarea></label>
  <p class="fine">Give a phone number or an email so we can confirm your trial.</p>
<?php $fields = ob_get_clean(); ?>
<?= partial('site/cat_form', ['kind' => 'trial_booking', 'slug' => $site['slug'], 'button' => $data['button'], 'interactive' => $data['interactive'], 'fields' => $fields, 'hidden' => []]) ?>
