<?php
/** @var array $rows @var string $filter @var array $labels @var array $counts @var array $actions @var ?string $flash */
use App\Services\Media;
?>
<h1>Template marketplace</h1>
<?php if ($flash): ?><div class="alert alert-ok"><?= e($flash) ?></div><?php endif; ?>

<nav class="tabs" aria-label="Status filter">
  <?php foreach ($labels as $key => $label): ?>
    <a class="<?= $filter === $key ? 'active' : '' ?>" href="/admin/marketplace?status=<?= e($key) ?>"><?= e($label) ?> <span class="muted">(<?= (int)($counts[$key] ?? 0) ?>)</span></a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?><p class="muted">Nothing here.</p><?php endif; ?>

<?php foreach ($rows as $r): $layout = jdecode($r['layout'], []); ?>
  <section class="panel">
    <h2><?= e($r['title']) ?> <span class="pill"><?= e($labels[$r['status']] ?? $r['status']) ?></span></h2>
    <p class="small muted">
      by <?= e($r['display_name']) ?> (<?= e($r['contact_email']) ?>) · hero <?= e($layout['hero'] ?? '') ?> · cards <?= e($layout['cards'] ?? '') ?> · <?= e($r['tier']) ?>
      · share <?= e(number_format((float)$r['revenue_share_pct'], 2)) ?>%
    </p>
    <?php if ($r['description']): ?><p><?= e($r['description']) ?></p><?php endif; ?>
    <?php if (!empty($r['preview_media_id'])): ?>
      <p class="small"><a href="<?= e(Media::url((int)$r['preview_media_id'])) ?>" target="_blank" rel="noopener">View preview image</a></p>
    <?php endif; ?>
    <?php if ($r['review_note']): ?><p class="small"><strong>Last note:</strong> <?= e($r['review_note']) ?></p><?php endif; ?>

    <?php foreach (['submit', 'approve', 'reject', 'publish', 'unpublish'] as $act): if (!in_array($r['status'], $actions[$act]['from'] ?? [], true) || $act === 'submit') continue; ?>
      <form method="post" action="/admin/marketplace/<?= (int)$r['id'] ?>/<?= e($act) ?>" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($filter) ?>">
        <?php if ($act === 'approve'): ?>
          <label>Revenue share % <input type="number" name="revenue_share_pct" step="0.01" min="0" max="100" value="70" required></label>
        <?php endif; ?>
        <?php if (in_array($act, ['approve', 'reject'], true)): ?>
          <label>Note to designer <input name="note" maxlength="500"></label>
        <?php endif; ?>
        <button class="btn-sm <?= $act === 'reject' || $act === 'unpublish' ? 'btn-ghost danger' : '' ?>" <?= $act === 'reject' || $act === 'unpublish' ? 'data-confirm="Are you sure?"' : '' ?>><?= e(ucfirst($act)) ?></button>
      </form>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>
