<p><a href="/admin/sites" class="small">← Sites</a></p>
<h1><?= e($site['name']) ?> <span class="pill pill-<?= e($site['status']) ?>"><?= e($site['status']) ?></span></h1>
<p class="muted">/<?= e($site['slug']) ?> · owner <a href="/admin/users/<?= (int)$site['user_id'] ?>"><?= e($site['email']) ?></a> · created <?= e($site['created_at']) ?>
  <?= $site['status_reason'] ? ' · reason: ' . e($site['status_reason']) : '' ?></p>
<p><a class="btn" href="<?= e($previewUrl) ?>" target="_blank" rel="noopener">Open preview</a>
   <?php if ($site['status'] === 'published'): ?><a class="btn" href="/<?= e($site['slug']) ?>" target="_blank" rel="noopener">Open live page</a><?php endif; ?></p>

<div class="grid-2 gap">
  <section class="panel">
    <h2>Moderation</h2>
    <form method="post" action="/admin/sites/<?= (int)$site['id'] ?>/status">
      <?= csrf_field() ?>
      <label>Reason (shown to owner) <input name="reason" maxlength="255"></label>
      <div class="form-actions">
        <?php if ($site['status'] !== 'suspended'): ?>
          <button class="btn btn-danger" name="action" value="suspend">Suspend</button>
          <?php if ($site['status'] === 'published'): ?><button class="btn" name="action" value="unpublish">Unpublish</button><?php endif; ?>
        <?php else: ?>
          <button class="btn" name="action" value="restore">Lift suspension (site stays offline until owner publishes)</button>
        <?php endif; ?>
      </div>
    </form>
  </section>
  <section class="panel">
    <h2>Change owner</h2>
    <form method="post" action="/admin/sites/<?= (int)$site['id'] ?>/status" class="inline-form">
      <?= csrf_field() ?>
      <label>New owner email <input type="email" name="email" required></label>
      <button class="btn" name="action" value="change_owner">Transfer</button>
    </form>
  </section>
</div>

<div class="grid-2 gap">
  <section class="panel">
    <h2>Directory featuring</h2>
    <p class="small"><?= $site['featured_until'] && $site['featured_until'] > now_sql() ? 'Featured until ' . e($site['featured_until']) . ' UTC' : 'Not featured.' ?></p>
    <form method="post" action="/admin/sites/<?= (int)$site['id'] ?>/status" class="inline-form">
      <?= csrf_field() ?>
      <label>Days <select name="days"><?php foreach ([7, 30, 90, 0] as $d): ?><option value="<?= $d ?>"><?= $d ?: 'Remove' ?></option><?php endforeach; ?></select></label>
      <button class="btn" name="action" value="feature">Apply</button>
    </form>
  </section>
  <section class="panel">
    <h2>Abuse risk</h2>
    <p class="stat-num"><?= (int)$site['abuse_score'] ?><small>/100</small></p>
    <form method="post" action="/admin/abuse/<?= (int)$site['id'] ?>/scan"><?= csrf_field() ?><button class="btn-sm">Rescan now</button></form>
  </section>
</div>

<section class="panel">
  <h2>Site-level overrides</h2>
  <table class="tbl small">
    <?php foreach ($overrides as $o): ?>
      <tr><td><?= e($o['feature_name']) ?></td><td><?= $o['is_enabled'] ? 'ON' : 'OFF' ?></td><td><code><?= e($o['limits'] ?? '') ?></code></td><td><?= e($o['expires_at'] ?? 'no expiry') ?></td><td><?= e($o['note']) ?></td>
        <td><form method="post" action="/admin/overrides/<?= (int)$o['id'] ?>/delete"><?= csrf_field() ?><input type="hidden" name="back" value="/admin/sites/<?= (int)$site['id'] ?>"><button class="btn-sm btn-ghost danger">Remove</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$overrides): ?><tr><td class="muted">None.</td></tr><?php endif; ?>
  </table>
</section>

<?= partial('admin/_override_form', ['scope' => 'site', 'scopeId' => (int)$site['id'], 'features' => $features, 'back' => '/admin/sites/' . $site['id'], 'heading' => 'Add site-level override']) ?>

<?php if ($resolved): ?>
  <section class="panel"><h2>Effective features</h2><?= partial('admin/_resolved', ['res' => $resolved]) ?></section>
<?php endif; ?>

<?php if ($reports): ?>
  <section class="panel">
    <h2>Reports</h2>
    <table class="tbl small"><?php foreach ($reports as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['target_type']) ?></td><td><?= e($r['reason']) ?></td><td><?= e($r['details']) ?></td><td><?= e($r['status']) ?></td></tr><?php endforeach; ?></table>
  </section>
<?php endif; ?>
