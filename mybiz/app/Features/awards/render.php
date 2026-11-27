<?php /** @var array $data */ ?>
<?php foreach (['awards' => 'Awards', 'press' => 'In the press'] as $key => $heading): if (empty($data[$key])) continue; ?>
  <div class="awards-group awards-<?= e($key) ?>">
    <h3 class="awards-heading"><?= e($heading) ?></h3>
    <ul class="awards-list">
      <?php foreach ($data[$key] as $item): ?>
        <li class="card awards-item">
          <div class="card-body">
            <?php if ($item['image']): ?><img src="<?= e($item['image']) ?>" alt="" loading="lazy" width="64" height="64" class="awards-logo"><?php endif; ?>
            <div>
              <strong><?= e($item['title']) ?></strong>
              <?php if ($item['subtitle']): ?><span class="meta"> · <?= e($item['subtitle']) ?></span><?php endif; ?>
              <?php if ($item['year']): ?><span class="meta"> · <?= (int)$item['year'] ?></span><?php endif; ?>
              <?php if ($item['date']): ?><span class="meta"> · <?= e($item['date']) ?></span><?php endif; ?>
              <?php if ($item['link']): ?><div><a href="<?= e($item['link']) ?>" target="_blank" rel="noopener nofollow">Read more</a></div><?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endforeach; ?>
