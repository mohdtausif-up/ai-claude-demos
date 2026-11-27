<?php /** @var array $data */ ?>
<div class="cat-search" data-cat-search>
  <label>Search products
    <input type="search" data-cat-search-input placeholder="e.g. organic milk" autocomplete="off" maxlength="80">
  </label>
  <p class="fine" data-cat-search-count aria-live="polite"><?= count($data['items']) ?> products</p>
  <ul class="cat-search-list">
    <?php foreach ($data['items'] as $it): ?>
      <li data-cat-search-item data-haystack="<?= e($it['haystack']) ?>">
        <strong><?= e($it['title']) ?></strong>
        <?php if ($it['category'] !== ''): ?><span class="fine"> · <?= e($it['category']) ?></span><?php endif; ?>
        <?php if ($it['price'] !== ''): ?> — <?= e($it['price']) ?><?php endif; ?>
        <?php if (!$it['available']): ?><span class="badge">Out of stock</span><?php endif; ?>
        <?php if ($it['tags']): ?><br><span class="fine"><?= e(implode(' · ', $it['tags'])) ?></span><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
