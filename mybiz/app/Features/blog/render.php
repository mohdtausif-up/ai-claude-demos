<?php /** @var array $data */ ?>
<div class="posts">
  <?php foreach ($data['posts'] as $p): $long = mb_strlen($p['body']) > 280; ?>
    <article class="card post<?= $p['is_pinned'] ? ' is-pinned' : '' ?>">
      <?php if ($p['image']): ?><img class="card-img" src="<?= e($p['image']) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
      <div class="card-body">
        <p class="meta"><?= $p['is_pinned'] ? '📌 ' : '' ?><?= e($p['date']) ?></p>
        <h3 class="card-title"><?= e($p['title']) ?></h3>
        <?php if ($long): ?>
          <p class="card-text"><?= nl2br(e(mb_substr($p['body'], 0, 260))) ?>…</p>
          <details><summary class="btn-sm">Read more</summary><p class="card-text"><?= nl2br(e($p['body'])) ?></p></details>
        <?php else: ?>
          <p class="card-text"><?= nl2br(e($p['body'])) ?></p>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>
