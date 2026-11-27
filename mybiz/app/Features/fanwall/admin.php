<?php
use App\Core\DB;
use App\Services\Media;
/** @var array $site @var array $ent */
$posts = DB::all("SELECT * FROM fanwall_posts WHERE site_id = ? ORDER BY FIELD(status,'pending','approved','reported','rejected'), created_at DESC LIMIT 200", [$site['id']]);
$media = Media::pathsFor(array_column($posts, 'media_id'));
$limit = (int)($ent['limits']['posts_per_month'] ?? 0);
$used = (int)DB::value("SELECT COUNT(*) FROM fanwall_posts WHERE site_id = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$site['id']]);
$label = ['pending' => 'Awaiting approval', 'approved' => 'Published', 'rejected' => 'Hidden', 'reported' => 'Reported to BizPage'];
?>
<div class="panel">
  <h2>Fanwall</h2>
  <p class="muted">Posts this month: <?= $used ?> / <?= $limit === -1 ? '∞' : $limit ?>. Nothing appears on your page until you approve it.</p>
  <?php if (!$posts): ?><p class="empty">No posts yet. Share your page with fans!</p><?php endif; ?>
  <?php foreach ($posts as $p): $img = media_url($media[(int)$p['media_id']] ?? null); ?>
    <div class="review-admin status-<?= e($p['status']) ?>" data-fan-id="<?= (int)$p['id'] ?>">
      <div class="ra-head">
        <strong><?= e($p['author_name']) ?></strong><?= $p['verified'] ? ' <span class="pill pill-active">Google ✓</span>' : '' ?>
        <span class="pill pill-<?= e($p['status']) ?>"><?= e($label[$p['status']]) ?></span>
        <?php if ($p['is_pinned']): ?><span class="pill">📌 Pinned</span><?php endif; ?>
        <span class="muted small"><?= e($p['created_at']) ?> UTC</span>
      </div>
      <p><?= nl2br(e($p['body'])) ?></p>
      <?php if ($img): ?><img src="<?= e($img) ?>" alt="" class="thumb" style="width:120px;height:auto"><?php endif; ?>
      <div class="ra-actions">
        <?php if (in_array($p['status'], ['pending', 'rejected'], true)): ?><button class="btn-sm" data-fan-action="approve">Approve</button><?php endif; ?>
        <?php if (in_array($p['status'], ['pending', 'approved'], true)): ?><button class="btn-sm" data-fan-action="reject">Hide</button><?php endif; ?>
        <?php if ($p['status'] === 'approved'): ?><button class="btn-sm" data-fan-action="<?= $p['is_pinned'] ? 'unpin' : 'pin' ?>"><?= $p['is_pinned'] ? 'Unpin' : 'Pin' ?></button><?php endif; ?>
        <?php if ($p['status'] !== 'reported'): ?><button class="btn-sm btn-ghost" data-fan-action="report">Report abuse</button><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>
