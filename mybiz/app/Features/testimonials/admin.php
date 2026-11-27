<?php
use App\Core\DB;
/** @var array $site @var array $ent */
$limit = (int)($ent['limits']['items'] ?? 0);
$rows = DB::all("SELECT id, author_name, rating, comment, is_featured FROM reviews WHERE site_id = ? AND status = 'approved' AND comment <> '' ORDER BY is_featured DESC, rating DESC, created_at DESC LIMIT 100", [$site['id']]);
$pinned = count(array_filter($rows, fn($r) => $r['is_featured']));
?>
<div class="panel">
  <h2>Testimonials</h2>
  <p class="muted">Pick the approved reviews to highlight (<?= $pinned ?> / <?= $limit === -1 ? '∞' : $limit ?> pinned). New reviews are approved in the Reviews tab.</p>
  <?php if (!$rows): ?><p class="empty">No approved reviews with a comment yet.</p><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <div class="review-admin" data-review-id="<?= (int)$r['id'] ?>">
      <div class="ra-head"><strong><?= e($r['author_name']) ?></strong><span class="stars"><?= str_repeat('★', (int)$r['rating']) ?></span>
        <?php if ($r['is_featured']): ?><span class="pill pill-active">Pinned</span><?php endif; ?></div>
      <p><?= e($r['comment']) ?></p>
      <button class="btn-sm" data-review-action="<?= $r['is_featured'] ? 'unfeature' : 'feature' ?>"><?= $r['is_featured'] ? 'Unpin' : 'Pin as testimonial' ?></button>
    </div>
  <?php endforeach; ?>
</div>
