<?php
/** Shared public form for the category modules. $fields is trusted HTML built by the feature partial (values escaped there). */
/** @var string $kind @var string $slug @var string $button @var bool $interactive @var string $fields @var array $hidden */
?>
<form class="cat-form" data-cat-form data-kind="<?= e($kind) ?>" data-slug="<?= e($slug) ?>">
  <?= $fields ?>
  <?php foreach ($hidden as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string)$v) ?>"><?php endforeach; ?>
  <input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
  <div data-captcha-slot></div>
  <div class="form-msg" role="status" aria-live="polite"></div>
  <button class="btn btn-primary" type="submit" <?= $interactive ? '' : 'disabled' ?>><?= e($button) ?></button>
</form>
<script src="/assets/js/cat-forms.js" defer></script>
