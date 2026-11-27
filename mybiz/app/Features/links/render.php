<?php /** @var array $data */ ?>
<div class="link-list">
  <?php foreach ($data['links'] as $l): ?>
    <a class="link-btn" href="<?= e($l['url']) ?>" target="_blank" rel="noopener nofollow" data-track="link" data-meta="<?= (int)$l['id'] ?>">
      <?= icon($l['icon'] ?: 'link') ?><span><?= e($l['label']) ?></span><?= icon('arrow', 'ico ico-end') ?>
    </a>
  <?php endforeach; ?>
</div>
