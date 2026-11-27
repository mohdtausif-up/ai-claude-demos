<?php /** @var array $data */ ?>
<link rel="stylesheet" href="/assets/css/cat-modules.css">
<div class="case-grid">
  <?php foreach ($data['cases'] as $c): ?>
    <article class="case card">
      <?php if ($c['cover'] !== ''): ?><img class="case-cover" src="<?= e($c['cover']) ?>" alt="<?= e($c['title']) ?>" loading="lazy" decoding="async"><?php endif; ?>
      <div class="card-body">
        <h3 class="card-title"><?= e($c['title']) ?></h3>
        <?php if ($c['client_type'] !== ''): ?><p class="meta"><?= e($c['client_type']) ?></p><?php endif; ?>
        <?php if ($c['summary'] !== ''): ?><p class="card-text"><?= e($c['summary']) ?></p><?php endif; ?>
        <a class="btn btn-sm" href="<?= e($c['url']) ?>">Read the case study</a>
      </div>
    </article>
  <?php endforeach; ?>
</div>
