<?php /** @var array $data */ ?>
<div class="grid-2">
  <?php foreach ($data['items'] as $m): ?>
    <article class="card">
      <?php if ($m['image']): ?><img src="<?= e($m['image']) ?>" alt="" loading="lazy"><?php endif; ?>
      <div class="card-body">
        <h3 class="card-title"><?= e($m['title']) ?><?php if ($m['price'] !== ''): ?> <span class="price"><?= e($m['price']) ?></span><?php endif; ?></h3>
        <?php if ($m['description'] !== ''): ?><p><?= nl2br(e($m['description'])) ?></p><?php endif; ?>
        <p class="fine">Ask us about this item in the enquiry form or on the phone.</p>
      </div>
    </article>
  <?php endforeach; ?>
</div>
