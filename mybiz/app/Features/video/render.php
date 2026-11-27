<?php /** @var array $data */ ?>
<div class="videos">
  <?php foreach ($data['videos'] as $v): ?>
    <figure class="video">
      <button type="button" class="video-facade" data-embed="<?= e($v['embed']) ?>" aria-label="Play video<?= $v['title'] ? ': ' . e($v['title']) : '' ?>"
        <?= $v['thumb'] ? 'style="background-image:url(\'' . e($v['thumb']) . '\')"' : '' ?>>
        <span class="play" aria-hidden="true">▶</span>
      </button>
      <?php if ($v['title']): ?><figcaption><?= e($v['title']) ?></figcaption><?php endif; ?>
    </figure>
  <?php endforeach; ?>
</div>
