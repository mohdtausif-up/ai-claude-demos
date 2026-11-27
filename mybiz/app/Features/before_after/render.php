<?php /** @var array $data @var array $site */ ?>
<link rel="stylesheet" href="/assets/css/cat-modules.css">
<div class="ba-grid">
  <?php foreach ($data['pairs'] as $p): $alt = $p['label'] !== '' ? $p['label'] : $site['name']; ?>
    <figure class="ba-item">
      <div class="ba-pair">
        <figure class="ba-side"><img src="<?= e($p['before']) ?>" alt="<?= e($alt . ' — before') ?>" loading="lazy" decoding="async"><figcaption>Before</figcaption></figure>
        <figure class="ba-side"><img src="<?= e($p['after']) ?>" alt="<?= e($alt . ' — after') ?>" loading="lazy" decoding="async"><figcaption>After</figcaption></figure>
      </div>
      <?php if ($p['label'] !== '' || $p['note'] !== ''): ?>
        <figcaption class="ba-caption">
          <?php if ($p['label'] !== ''): ?><strong><?= e($p['label']) ?></strong><?php endif; ?>
          <?php if ($p['note'] !== ''): ?><span class="meta"><?= e($p['note']) ?></span><?php endif; ?>
        </figcaption>
      <?php endif; ?>
    </figure>
  <?php endforeach; ?>
</div>
