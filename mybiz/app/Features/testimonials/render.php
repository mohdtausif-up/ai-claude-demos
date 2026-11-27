<?php /** @var array $data */ ?>
<div class="carousel" data-carousel tabindex="0" aria-roledescription="carousel" aria-label="Testimonials">
  <?php foreach ($data['items'] as $i => $t): ?>
    <blockquote class="slide card" aria-roledescription="slide" aria-label="<?= $i + 1 ?> of <?= count($data['items']) ?>">
      <div class="card-body">
        <div class="stars" aria-label="<?= (int)$t['rating'] ?> out of 5"><?= str_repeat('★', (int)$t['rating']) ?></div>
        <p class="quote">“<?= e($t['comment']) ?>”</p>
        <footer class="meta">— <?= e($t['author_name']) ?><?= $t['verified'] ? ' <span class="verified">✓</span>' : '' ?></footer>
      </div>
    </blockquote>
  <?php endforeach; ?>
</div>
