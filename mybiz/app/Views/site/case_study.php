<?php /** @var array $case @var array $photos @var string $cover @var string $back @var array $site */ ?>
<link rel="stylesheet" href="/assets/css/cat-modules.css">
<article class="case-page">
  <p class="fine"><a href="<?= e($back) ?>">← Back to <?= e($site['name']) ?></a></p>
  <h1><?= e($case['title']) ?></h1>
  <?php if ($case['client_type'] !== ''): ?><p class="meta">Client: <?= e($case['client_type']) ?></p><?php endif; ?>
  <?php if ($cover !== ''): ?><img class="case-hero" src="<?= e($cover) ?>" alt="<?= e($case['title']) ?>" decoding="async"><?php endif; ?>
  <?php foreach (['challenge' => 'The challenge', 'approach' => 'Our approach', 'result' => 'The result'] as $field => $heading): ?>
    <?php if (trim((string)$case[$field]) !== ''): ?>
      <section class="case-part">
        <h2><?= e($heading) ?></h2>
        <p><?= nl2br(e($case[$field])) ?></p>
      </section>
    <?php endif; ?>
  <?php endforeach; ?>
  <?php if ($photos): ?>
    <div class="case-gallery">
      <?php foreach ($photos as $p): ?>
        <figure><img src="<?= e($p['url']) ?>" alt="<?= e($p['caption'] !== '' ? $p['caption'] : $case['title']) ?>" loading="lazy" decoding="async"><?php if ($p['caption'] !== ''): ?><figcaption><?= e($p['caption']) ?></figcaption><?php endif; ?></figure>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</article>
