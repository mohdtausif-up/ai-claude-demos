<?php /** @var array $data */ ?>
<div class="team">
  <?php foreach ($data['people'] as $p): ?>
    <article class="card person">
      <div class="person-photo">
        <?php if ($p['photo']): ?><img src="<?= e($p['photo']) ?>" alt="<?= e($p['name']) ?>" loading="lazy" decoding="async"><?php else: ?><span aria-hidden="true"><?= e(mb_substr($p['name'], 0, 1)) ?></span><?php endif; ?>
        <?php if ($p['badge'] !== ''): ?><span class="person-badge"><?= e($p['badge']) ?></span><?php endif; ?>
      </div>
      <div class="card-body">
        <h3 class="card-title"><?= e($p['name']) ?></h3>
        <?php if ($p['role']): ?><p class="meta"><?= e($p['role']) ?></p><?php endif; ?>
        <?php foreach ($p['extra'] as $k => $v): ?><p class="meta"><strong><?= e($k) ?>:</strong>&nbsp;<?= e($v) ?></p><?php endforeach; ?>
        <?php if ($p['bio']): ?><p class="card-text"><?= nl2br(e($p['bio'])) ?></p><?php endif; ?>
        <?php if ($p['instagram'] || $p['linkedin']): ?>
          <p class="person-links">
            <?php if ($p['instagram']): ?><a href="<?= e($p['instagram']) ?>" target="_blank" rel="noopener" aria-label="<?= e($p['name']) ?> on Instagram"><?= icon('instagram') ?></a><?php endif; ?>
            <?php if ($p['linkedin']): ?><a href="<?= e($p['linkedin']) ?>" target="_blank" rel="noopener" aria-label="<?= e($p['name']) ?> on LinkedIn"><?= icon('linkedin') ?></a><?php endif; ?>
          </p>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>
