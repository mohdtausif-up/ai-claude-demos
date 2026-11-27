<h1>Moderation queue</h1>
<p class="muted"><?= (int)$pendingReviews ?> reviews are awaiting owner approval platform-wide (owners moderate their own reviews; reports escalate here).</p>
<p><?php foreach (['open', 'resolved', 'dismissed'] as $s): ?><a class="btn-sm <?= $status === $s ? 'btn-primary' : '' ?>" href="?status=<?= $s ?>"><?= ucfirst($s) ?></a> <?php endforeach; ?></p>
<?php if (!$reports): ?><div class="empty-state">Nothing here. 🎉</div><?php endif; ?>
<?php foreach ($reports as $r): ?>
  <div class="panel">
    <div class="collection-head">
      <h2><?= e(ucfirst($r['target_type'])) ?> report — <?= e($r['reason']) ?></h2>
      <span class="muted small"><?= e($r['created_at']) ?> · by <?= e($r['reporter']) ?></span>
    </div>
    <p>Site: <a href="/admin/sites/<?= (int)$r['site_id'] ?>"><?= e($r['site_name']) ?></a> (/<?= e($r['slug']) ?>) <span class="pill pill-<?= e($r['site_status']) ?>"><?= e($r['site_status']) ?></span></p>
    <?php if ($r['details']): ?><p><strong>Details:</strong> <?= nl2br(e($r['details'])) ?></p><?php endif; ?>
    <?php if (in_array($r['target_type'], ['review', 'fanwall_post'], true)): ?>
      <blockquote class="tip"><?= $r['rating'] ? str_repeat('★', (int)$r['rating']) . ' — ' : '' ?><?= e($r['author_name']) ?>: <?= nl2br(e($r['review_comment'])) ?></blockquote>
    <?php endif; ?>
    <?php if ($r['status'] === 'open'): ?>
      <form method="post" action="/admin/reports/<?= (int)$r['id'] ?>" class="form-actions">
        <?= csrf_field() ?>
        <?php if (in_array($r['target_type'], ['review', 'fanwall_post'], true)): ?>
          <button class="btn btn-danger" name="action" value="remove_review">Remove content</button>
          <button class="btn" name="action" value="restore_review">Keep (publish)</button>
        <?php else: ?>
          <button class="btn btn-danger" name="action" value="suspend_site">Suspend site</button>
        <?php endif; ?>
        <button class="btn btn-ghost" name="action" value="dismiss">Dismiss</button>
      </form>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
