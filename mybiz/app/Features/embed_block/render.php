<?php /** @var array $data */ ?>
<div class="embeds">
  <?php foreach ($data['embeds'] as $e): ?>
    <figure class="embed card">
      <?php if ($e['title']): ?><figcaption class="card-body"><strong><?= e($e['title']) ?></strong></figcaption><?php endif; ?>
      <!-- Opaque-origin sandbox: the embed cannot read cookies, storage or this page. -->
      <iframe src="<?= e($e['src']) ?>" title="<?= e($e['title'] ?: 'Embedded content') ?>" loading="lazy" style="height: <?= (int)$e['height'] ?>px"
        sandbox="allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer"></iframe>
    </figure>
  <?php endforeach; ?>
</div>
