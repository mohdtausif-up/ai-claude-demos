<?php /** @var array $site @var string $text */ ?>
<div class="order-page" style="max-width:560px">
  <h1><?= e($site['name']) ?></h1>
  <p class="alert alert-err"><?= e($text) ?></p>
  <p><a href="/<?= e($site['slug']) ?>">← Back to the page</a></p>
</div>
