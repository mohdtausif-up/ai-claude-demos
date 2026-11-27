<?php /** @var array $data */ ?>
<div class="link-list">
  <?php foreach ($data['files'] as $f): ?>
    <a class="link-btn" href="<?= e(media_url($f['path'])) ?>" download data-track="link">
      <?= icon('menu') ?>
      <span><?= e($f['title']) ?><?php if ($f['description']): ?><small class="d-block fine"><?= e($f['description']) ?></small><?php endif; ?></span>
      <small class="fine">PDF · <?= e(number_format($f['size'] / 1048576, 1)) ?> MB</small>
    </a>
  <?php endforeach; ?>
</div>
