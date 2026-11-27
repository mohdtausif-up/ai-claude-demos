<?php /** @var array $data */ ?>
<?php foreach ($data['groups'] as $g): ?>
  <h3><?= e($g['label']) ?></h3>
  <ul>
    <?php foreach ($g['places'] as $p): ?>
      <li>
        <strong><?= e($p['name']) ?></strong>
        <?php $meta = array_filter([$p['distance'], $p['travel_time']], fn($v) => $v !== ''); ?>
        <?php if ($meta): ?> — <?= e(implode(' · ', $meta)) ?><?php endif; ?>
        <?php if ($p['note'] !== ''): ?><br><span class="fine"><?= e($p['note']) ?></span><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endforeach; ?>
