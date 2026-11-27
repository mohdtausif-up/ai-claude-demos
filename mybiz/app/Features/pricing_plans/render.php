<?php /** @var array $data @var array $site */ ?>
<div class="pp-grid">
  <?php foreach ($data['plans'] as $p): ?>
    <article class="card pp<?= $p['is_highlighted'] ? ' is-highlight' : '' ?>">
      <div class="card-body">
        <?php if ($p['is_highlighted']): ?><span class="badge badge-upcoming">Most popular</span><?php endif; ?>
        <h3 class="card-title"><?= e($p['name']) ?></h3>
        <?php if ($p['price'] !== null): ?>
          <p class="pp-price"><?= e(money($p['price'], $site)) ?><?php if ($p['period']): ?><small> / <?= e($p['period']) ?></small><?php endif; ?></p>
        <?php endif; ?>
        <?php if ($p['lines']): ?><ul class="pp-lines"><?php foreach ($p['lines'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($p['cta_url']): ?>
          <a class="btn <?= $p['is_highlighted'] ? 'btn-primary' : '' ?>" href="<?= e($p['cta_url']) ?>" target="_blank" rel="noopener" data-track="<?= str_contains($p['cta_url'], 'wa.me') ? 'whatsapp' : 'link' ?>"><?= e($p['cta_label'] ?: 'Choose') ?></a>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>
