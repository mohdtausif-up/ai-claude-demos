<?php /** @var array $data @var array $ctx */ ?>
<?php if (!$data['posts']): ?><p class="muted">Be the first to post on the wall!</p><?php endif; ?>
<div class="fanwall">
  <?php foreach ($data['posts'] as $p): ?>
    <article class="card fan-post<?= $p['is_pinned'] ? ' is-pinned' : '' ?>">
      <?php if ($p['image']): ?><img class="card-img" src="<?= e($p['image']) ?>" alt="Photo from <?= e($p['author_name']) ?>" loading="lazy" decoding="async"><?php endif; ?>
      <div class="card-body">
        <?php if ($p['is_pinned']): ?><span class="badge badge-upcoming">📌 Pinned</span><?php endif; ?>
        <p><?= nl2br(e($p['body'])) ?></p>
        <div class="card-actions">
          <span class="meta">— <?= e($p['author_name']) ?><?= $p['verified'] ? ' <span class="verified" title="Signed in with Google">✓</span>' : '' ?></span>
          <?php if ($ctx['likes']): ?><?= like_btn('fanwall_post', (int)$p['id'], $p['likes']) ?><?php endif; ?>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<details class="review-form-wrap">
  <summary class="btn">Post on the wall</summary>
  <form class="review-form card" data-public-form="fanwall" enctype="multipart/form-data">
    <div class="card-body">
      <div data-visitor-slot></div>
      <label data-anon-only>Your name <input name="name" maxlength="100" autocomplete="name"></label>
      <label>Message <textarea name="body" maxlength="1000" rows="3" required></textarea></label>
      <label>Photo (optional) <input type="file" name="photo" accept="image/*"></label>
      <div data-captcha-slot></div>
      <label class="hp" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
      <button class="btn btn-primary" type="submit" <?= $data['interactive'] ? '' : 'disabled' ?>>Send</button>
      <p class="form-msg" role="status"></p>
      <p class="fine">Posts appear after the business approves them.</p>
    </div>
  </form>
</details>
