<?php
/** @var array $data @var array $site @var string $label @var array $ctx */
$tagLabels = \App\Services\CategoryPack::tagLabels($ctx['pack'], 'catalog_items')
    + ['veg' => 'Veg', 'nonveg' => 'Non-veg', 'spicy' => 'Spicy', 'new' => 'New', 'bestseller' => 'Bestseller', 'recommended' => 'Recommended'];
$showTabs = count($data['groups']) > 1;
// Owner-defined WhatsApp message template (C15); placeholders: {item} {price} {business}
$tpl = trim((string)($ctx['waTemplate'] ?? '')) ?: 'Hi {business}, I would like to order: {item}';
$waText = fn(array $it) => strtr($tpl, ['{item}' => $it['title'], '{price}' => money($it['price'], $site), '{business}' => $site['name']]);
?>
<?php if ($showTabs): ?>
<nav class="chips" aria-label="<?= e($label) ?> categories">
  <?php foreach ($data['groups'] as $i => $g): ?>
    <a class="chip" href="#cat-<?= $i ?>"><?= e($g['name']) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php foreach ($data['groups'] as $i => $g): ?>
  <div class="cat-group" id="cat-<?= $i ?>">
    <?php if ($g['name'] !== ''): ?><h3 class="cat-title"><?= e($g['name']) ?></h3><?php endif; ?>
    <div class="cards">
      <?php foreach ($g['items'] as $it): ?>
        <article class="card item<?= $it['is_available'] ? '' : ' is-out' ?>">
          <?php if ($it['image']): ?>
            <img class="card-img" src="<?= e($it['image']) ?>"<?= $it['srcset'] ? ' srcset="' . e($it['srcset']) . '" sizes="(min-width: 900px) 320px, 90vw"' : '' ?> alt="<?= e($it['title']) ?>" loading="lazy" decoding="async">
          <?php endif; ?>
          <div class="card-body">
            <div class="item-head">
              <h4 class="card-title"><?= e($it['title']) ?></h4>
              <?php if ($it['price'] !== null): ?><span class="price"><?= e(money($it['price'], $site)) ?></span><?php endif; ?>
            </div>
            <?php if ($it['tags'] || !$it['is_available']): ?>
              <div class="tags">
                <?php foreach ($it['tags'] as $t): ?><span class="tag tag-<?= e($t) ?>"><?= e($tagLabels[$t] ?? $t) ?></span><?php endforeach; ?>
                <?php if (!$it['is_available']): ?><span class="tag tag-out">Unavailable</span><?php endif; ?>
              </div>
            <?php endif; ?>
            <?php foreach ($it['extra'] as $k => $v): ?><p class="meta"><strong><?= e($k) ?>:</strong>&nbsp;<?= e($v) ?></p><?php endforeach; ?>
            <?php if ($it['description']): ?><p class="card-text"><?= nl2br(e($it['description'])) ?></p><?php endif; ?>
            <div class="card-actions">
              <?php if ($ctx['likes']): ?><?= like_btn('catalog_item', (int)$it['id'], $it['likes']) ?><?php endif; ?>
              <?php if ($data['whatsapp'] && $it['is_available']): ?>
                <a class="btn-sm" data-track="whatsapp" target="_blank" rel="noopener"
                   href="https://wa.me/<?= e($data['whatsapp']) ?>?text=<?= rawurlencode($waText($it)) ?>">Order on WhatsApp</a>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
<?php endforeach; ?>
