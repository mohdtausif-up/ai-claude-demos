<?php /** @var array $data */ ?>
<div class="grid-2 combo-grid">
  <?php foreach ($data['combos'] as $c): ?>
    <article class="card combo">
      <?php if ($c['image']): ?><img src="<?= e($c['image']) ?>" alt="" loading="lazy"><?php endif; ?>
      <div class="card-body">
        <h3 class="card-title"><?= e($c['title']) ?><?php if ($c['price'] !== ''): ?> <span class="price"><?= e($c['price']) ?></span><?php endif; ?></h3>
        <ul>
          <?php foreach ($c['items'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?>
        </ul>
        <?php if ($c['description'] !== ''): ?><p class="fine"><?= e($c['description']) ?></p><?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>
