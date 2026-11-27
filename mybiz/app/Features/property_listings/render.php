<?php /** @var array $data @var array $site */ ?>
<link rel="stylesheet" href="/assets/css/cat-modules.css">
<div class="prop-grid">
  <?php foreach ($data['listings'] as $l): ?>
    <article class="prop card">
      <?php if ($l['cover'] !== ''): ?><img class="prop-cover" src="<?= e($l['cover']) ?>" alt="<?= e($l['title']) ?>" loading="lazy" decoding="async"><?php endif; ?>
      <div class="card-body">
        <div class="prop-head">
          <?php if ($l['type_label'] !== ''): ?><span class="pill"><?= e($l['type_label']) ?></span><?php endif; ?>
          <?php if ($l['status_label'] !== ''): ?><span class="pill <?= in_array($l['status'], ['sold', 'let'], true) ? 'pill-locked' : 'pill-active' ?>"><?= e($l['status_label']) ?></span><?php endif; ?>
        </div>
        <h3 class="card-title"><?= e($l['title']) ?></h3>
        <p class="prop-price"><?= e($l['price_label']) ?></p>
        <p class="meta">
          <?php $specs = array_filter([$l['location'], $l['area'], $l['bedrooms'] !== null ? $l['bedrooms'] . ' bed' . ($l['bedrooms'] === 1 ? '' : 's') : '']); ?>
          <?= e(implode(' · ', $specs)) ?>
        </p>
        <?php if ($l['description'] !== ''): ?><p class="card-text"><?= nl2br(e($l['description'])) ?></p><?php endif; ?>
        <?php if ($l['photos']): ?>
          <ul class="prop-photos">
            <?php foreach ($l['photos'] as $ph): ?><li><img src="<?= e($ph['url']) ?>" alt="<?= e($ph['caption'] !== '' ? $ph['caption'] : $l['title']) ?>" loading="lazy" decoding="async"></li><?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <details class="prop-enquire">
          <summary class="btn btn-sm">Enquire about this property</summary>
          <?php ob_start(); ?>
            <label>Name <input name="name" required maxlength="100" autocomplete="name"></label>
            <label>Email <input type="email" name="email" maxlength="190" autocomplete="email"></label>
            <label>Phone <input type="tel" name="phone" maxlength="40" autocomplete="tel"></label>
            <label>Message <textarea name="message" maxlength="1000" rows="2"></textarea></label>
          <?php $fields = ob_get_clean(); ?>
          <?= partial('site/cat_form', ['kind' => 'property_listings', 'slug' => $site['slug'], 'button' => 'Send enquiry', 'interactive' => $data['interactive'], 'fields' => $fields, 'hidden' => ['property_id' => $l['id']]]) ?>
        </details>
      </div>
    </article>
  <?php endforeach; ?>
</div>
