<?php
use App\Core\DB;
/** @var array $site @var array $ent */
$reviews = DB::all("SELECT r.*, m.path AS photo_path FROM reviews r LEFT JOIN media m ON m.id = r.media_id WHERE r.site_id = ? ORDER BY FIELD(r.status,'pending','approved','reported','rejected'), r.created_at DESC LIMIT 200", [$site['id']]);
$canReply = !empty($ent['limits']['reply']);
$statusLabel = ['pending' => 'Awaiting approval', 'approved' => 'Published', 'rejected' => 'Hidden', 'reported' => 'Reported to BizPage'];
?>
<div class="panel">
  <h2>Reviews</h2>
  <p><a class="btn btn-sm" href="/dashboard/sites/<?= (int)$site["id"] ?>/reviews.csv">Export all reviews (CSV)</a></p>
  <p class="muted">New reviews stay hidden until you approve them. You can hide a review or report abusive ones to the BizPage team; reviews can't be deleted by owners.</p>
  <?php if (!$reviews): ?>
    <p class="empty">No reviews yet. Share your page link and ask happy customers to leave one.</p>
  <?php endif; ?>
  <div class="review-admin-list">
    <?php foreach ($reviews as $r): ?>
      <div class="review-admin status-<?= e($r['status']) ?>" data-review-id="<?= (int)$r['id'] ?>">
        <div class="ra-head">
          <strong><?= e($r['author_name']) ?></strong>
          <span class="stars"><?= str_repeat('★', (int)$r['rating']) ?><?= str_repeat('☆', 5 - (int)$r['rating']) ?></span>
          <span class="pill pill-<?= e($r['status']) ?>"><?= e($statusLabel[$r['status']]) ?></span>
          <span class="muted small"><?= e($r['created_at']) ?> UTC</span>
        </div>
        <?php if ($r['comment']): ?><p><?= nl2br(e($r['comment'])) ?></p><?php endif; ?>
        <?php if (!empty($r["photo_path"])): ?><img class="review-photo" src="<?= e(media_url($r["photo_path"])) ?>" alt="Photo attached to the review by <?= e($r["author_name"]) ?>" loading="lazy" width="120"><?php endif; ?>
        <div class="ra-actions">
          <?php if ($r['status'] !== 'approved' && $r['status'] !== 'reported'): ?><button class="btn-sm" data-review-action="approve">Approve</button><?php endif; ?>
          <?php if ($r['status'] === 'approved' || $r['status'] === 'pending'): ?><button class="btn-sm" data-review-action="reject">Hide</button><?php endif; ?>
          <?php if ($r['status'] !== 'reported'): ?><button class="btn-sm btn-ghost" data-review-action="report">Report abuse</button><?php endif; ?>
        </div>
        <?php if ($canReply): ?>
          <form class="ra-reply" data-review-reply>
            <textarea name="reply" rows="2" maxlength="1000" placeholder="Write a public reply…"><?= e($r['owner_reply']) ?></textarea>
            <button class="btn-sm" type="submit">Save reply</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if (!$canReply): ?>
    <div class="locked-hint"><?= icon('lock') ?> Reply publicly to reviews with <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
</div>
