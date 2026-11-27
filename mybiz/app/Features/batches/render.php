<?php /** @var array $data */ ?>
<link rel="stylesheet" href="/assets/css/cat-modules.css">
<ol class="batch-list">
  <?php foreach ($data['batches'] as $b): $when = new DateTimeImmutable($b['start_date']); ?>
    <li class="batch batch-<?= e($b['display_status']) ?>">
      <time class="batch-date" datetime="<?= e($when->format('c')) ?>">
        <span class="batch-day"><?= e($when->format('j')) ?></span>
        <span class="batch-month"><?= e($when->format('M')) ?></span>
      </time>
      <div class="batch-body">
        <strong><?= e($b['title']) ?></strong>
        <?php if ($b['schedule'] !== ''): ?><span class="meta"><?= e($b['schedule']) ?></span><?php endif; ?>
        <span class="meta"><?= e($when->format('D, j M Y · g:i A')) ?></span>
      </div>
      <span class="pill <?= $b['display_status'] === 'full' ? 'pill-locked' : 'pill-active' ?>">
        <?= $b['display_status'] === 'full' ? 'Full' : 'Open' ?><?php if ($b['seats_text'] !== ''): ?> · <?= e($b['seats_text']) ?><?php endif; ?>
      </span>
    </li>
  <?php endforeach; ?>
</ol>
