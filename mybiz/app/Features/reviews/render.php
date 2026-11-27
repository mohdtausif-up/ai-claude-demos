<?php /** @var array $data @var array $site */
$stars = fn(float $n) => str_repeat('★', (int)round($n)) . str_repeat('☆', 5 - (int)round($n));
?>
<?php if ($data['count']): ?>
  <p class="rating-summary"><span class="stars" aria-hidden="true"><?= $stars($data['avg']) ?></span>
    <strong><?= e($data['avg']) ?></strong> / 5 · <?= (int)$data['count'] ?> review<?= $data['count'] === 1 ? '' : 's' ?></p>
<?php endif; ?>
<div class="reviews">
  <?php foreach ($data['reviews'] as $r): ?>
    <blockquote class="card review">
      <div class="card-body">
        <div class="stars" aria-label="<?= (int)$r['rating'] ?> out of 5 stars"><?= $stars((float)$r['rating']) ?></div>
        <?php if ($r['comment']): ?><p><?= nl2br(e($r['comment'])) ?></p><?php endif; ?>
        <?php if (!empty($r['photo'])): ?><img class="review-photo" src="<?= e($r['photo']) ?>" alt="Photo shared by <?= e($r['author_name']) ?>" loading="lazy" decoding="async"><?php endif; ?>
        <footer class="meta">— <?= e($r['author_name']) ?><?= !empty($r['verified']) ? ' <span class="verified" title="Signed in with Google">✓</span>' : '' ?>,<?= e((new DateTimeImmutable($r['created_at']))->format('M Y')) ?></footer>
        <?php if ($r['owner_reply']): ?><div class="owner-reply"><strong>Reply from <?= e($site['name']) ?>:</strong> <?= nl2br(e($r['owner_reply'])) ?></div><?php endif; ?>
      </div>
    </blockquote>
  <?php endforeach; ?>
</div>
<details class="review-form-wrap">
  <summary class="btn">Write a review</summary>
  <form class="review-form card" data-review-form data-slug="<?= e($data['slug']) ?>">
    <div class="card-body">
      <fieldset class="star-input">
        <legend>Your rating</legend>
        <?php for ($i = 5; $i >= 1; $i--): ?>
          <input type="radio" id="rv-star-<?= $i ?>" name="rating" value="<?= $i ?>" <?= $i === 5 ? 'required' : '' ?>>
          <label for="rv-star-<?= $i ?>" title="<?= $i ?> stars">★</label>
        <?php endfor; ?>
      </fieldset>
      <div data-visitor-slot></div>
      <label data-anon-only>Your name <input name="name" maxlength="100" autocomplete="name"></label>
      <label>Your review <textarea name="comment" maxlength="1000" rows="3"></textarea></label>
      <label>Add a photo (optional, JPG/PNG/WebP/GIF, shown after approval) <input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif"></label>
      <div data-captcha-slot></div>
      <label class="hp" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
      <button class="btn btn-primary" type="submit" <?= $data['interactive'] ? '' : 'disabled' ?>>Submit review</button>
      <p class="form-msg" role="status"></p>
      <p class="fine">Reviews appear after the business approves them.</p>
    </div>
  </form>
</details>
