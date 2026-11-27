<?php /** @var array $data */ ?>
<?php foreach ($data['groups'] as $g): ?>
  <h3 id="occasion-<?= e($g['key']) ?>"><?= e($g['label']) ?></h3>
  <div class="grid-2">
    <?php foreach ($g['items'] as $it): ?>
      <div class="card">
        <?php if ($it['image']): ?><img src="<?= e($it['image']) ?>" alt="" loading="lazy"><?php endif; ?>
        <div class="card-body">
          <strong><?= e($it['title']) ?></strong>
          <?php if ($it['price'] !== ''): ?> — <?= e($it['price']) ?><?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
