<?php
use App\Services\Directory;
/** @var array $res @var array $categories @var array $cities */
$qs = fn(array $over) => '?' . http_build_query(array_filter(['q' => $q] + $over, fn($v) => $v !== '' && $v !== null));
$base = '/directory' . ($cat ? '/' . $cat['key'] : '') . ($city ? '/' . Directory::citySlug($city) : '');
?>
<section class="container mk-section dir">
  <h1><?= e($cat ? $cat['name'] : 'Discover local businesses') ?><?= $cityName ? ' in ' . e(ucwords(str_replace('-', ' ', $cityName))) : '' ?></h1>
  <form class="dir-search" method="get" action="<?= e($base) ?>" role="search">
    <input name="q" value="<?= e($q) ?>" placeholder="Search cafés, salons, florists…" aria-label="Search">
    <button class="btn btn-primary">Search</button>
  </form>
  <nav class="chips dir-cats" aria-label="Categories">
    <a class="chip<?= !$cat ? ' is-active' : '' ?>" href="/directory<?= e($qs([])) ?>">All</a>
    <?php foreach ($categories as $c): ?><a class="chip<?= $cat && $cat['key'] === $c['key'] ? ' is-active' : '' ?>" href="/directory/<?= e($c['key']) ?><?= e($qs([])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
  </nav>
  <?php if ($cities): ?>
    <p class="small muted dir-cities">Cities:
      <?php foreach ($cities as $ct): ?><a class="chip chip-sm" href="<?= e($cat ? '/directory/' . $cat['key'] . '/' . Directory::citySlug($ct['city']) : '/directory?city=' . rawurlencode($ct['city'])) ?>"><?= e($ct['city']) ?> (<?= (int)$ct['n'] ?>)</a><?php endforeach; ?>
    </p>
  <?php endif; ?>
  <p class="muted small"><?= (int)$res['total'] ?> business<?= $res['total'] === 1 ? '' : 'es' ?></p>
  <?php if (!$res['rows']): ?><div class="empty-state">No businesses match yet. <a href="/login">Add yours for free →</a></div><?php endif; ?>
  <div class="dir-grid">
    <?php foreach ($res['rows'] as $s): ?>
      <a class="dir-card<?= $s['featured'] ? ' is-featured' : '' ?>" href="/<?= e($s['slug']) ?>?src=directory">
        <span class="dir-cover"<?= $s['cover'] ? ' style="background-image:url(\'' . e($s['cover']) . '\')"' : '' ?>>
          <?php if ($s['featured']): ?><span class="dir-flag">Featured</span><?php endif; ?>
        </span>
        <span class="dir-body">
          <?php if ($s['logo']): ?><img src="<?= e($s['logo']) ?>" alt="" class="dir-logo" loading="lazy"><?php endif; ?>
          <strong><?= e($s['name']) ?></strong>
          <span class="muted small"><?= e($s['category']) ?><?= $s['city'] ? ' · ' . e($s['city']) : '' ?></span>
          <?php if ($s['avg_rating']): ?><span class="small"><span class="stars">★</span> <?= e(round((float)$s['avg_rating'], 1)) ?> (<?= (int)$s['n_reviews'] ?>)</span><?php endif; ?>
          <span class="small"><?= e(mb_strimwidth((string)$s['tagline'], 0, 90, '…')) ?></span>
        </span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if ($res['pages'] > 1): ?>
    <nav class="pager" aria-label="Pages">
      <?php if ($page > 1): ?><a class="btn-sm" href="<?= e($base . $qs(['page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
      <span class="small muted">Page <?= (int)$page ?> of <?= (int)$res['pages'] ?></span>
      <?php if ($page < $res['pages']): ?><a class="btn-sm" href="<?= e($base . $qs(['page' => $page + 1])) ?>">Next →</a><?php endif; ?>
    </nav>
  <?php endif; ?>
  <p class="mk-final"><a class="btn btn-primary" href="/login">List your business for free</a></p>
</section>
