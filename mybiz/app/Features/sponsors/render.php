<?php /** @var array $data */ $names = ['gold' => 'Gold sponsors', 'silver' => 'Silver sponsors', 'bronze' => 'Bronze sponsors', 'partner' => 'Partners']; ?>
<?php foreach ($data['tiers'] as $tier => $list): ?>
  <h3 class="cat-title"><?= e($names[$tier] ?? $tier) ?></h3>
  <div class="sponsors sponsors-<?= e($tier) ?>">
    <?php foreach ($list as $s): ?>
      <a class="sponsor card" <?= $s['url'] ? 'href="' . e($s['url']) . '" target="_blank" rel="noopener sponsored" data-track="link"' : '' ?>>
        <?php if ($s['logo']): ?><img src="<?= e($s['logo']) ?>" alt="<?= e($s['name']) ?>" loading="lazy" decoding="async"><?php else: ?><span><?= e($s['name']) ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
