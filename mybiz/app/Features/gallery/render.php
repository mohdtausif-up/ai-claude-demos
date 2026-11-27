<?php /** @var array $data @var array $ctx @var array $site */ ?>
<?php foreach ($data['albums'] as $album => $photos): ?>
  <?php if ($album !== ''): ?><h3 class="cat-title"><?= e($album) ?></h3><?php endif; ?>
  <div class="gallery" data-lightbox>
    <?php foreach ($photos as $p): ?>
      <figure class="g-item">
        <a href="<?= e($p['url']) ?>" data-caption="<?= e($p['caption']) ?>">
          <img src="<?= e($p['url']) ?>"<?= $p['srcset'] ? ' srcset="' . e($p['srcset']) . '" sizes="(min-width: 900px) 200px, 45vw"' : '' ?> alt="<?= e($p['caption'] ?: $site['name'] . ' photo') ?>" loading="lazy" decoding="async">
        </a>
        <?php if ($p['caption'] || $ctx['likes']): ?>
          <figcaption>
            <span><?= e($p['caption']) ?></span>
            <?php if ($ctx['likes']): ?><?= like_btn('gallery_item', $p['id'], $p['likes']) ?><?php endif; ?>
          </figcaption>
        <?php endif; ?>
      </figure>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
