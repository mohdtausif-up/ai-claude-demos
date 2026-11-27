<?php /** @var array $data */ $c = $data['c']; ?>
<div class="big-countdown card">
  <div class="card-body">
    <h3><?= e($c['title']) ?></h3>
    <?php if ($c['ended']): ?>
      <p class="bc-after"><?= e($c['message_after']) ?></p>
    <?php else: ?>
      <div class="bc-digits" data-bigcount="<?= (int)$c['target_ts'] ?>" data-after="<?= e($c['message_after']) ?>" aria-live="off">
        <span><b data-u="d">–</b><small>days</small></span><span><b data-u="h">–</b><small>hours</small></span>
        <span><b data-u="m">–</b><small>min</small></span><span><b data-u="s">–</b><small>sec</small></span>
      </div>
      <p class="fine"><?= e((new DateTimeImmutable($c['target_at']))->format('l j F Y, g:i A')) ?></p>
    <?php endif; ?>
    <?php if ($c['link_url']): ?><a class="btn btn-primary" href="<?= e($c['link_url']) ?>" target="_blank" rel="noopener" data-track="link"><?= e($c['link_label'] ?: 'Learn more') ?></a><?php endif; ?>
  </div>
</div>
