<p><a href="/admin/users" class="small">← Users</a></p>
<h1><?= e($user['email']) ?> <span class="pill pill-<?= $user['deleted_at'] ? 'suspended' : e($user['status']) ?>"><?= $user['deleted_at'] ? 'deleted' : e($user['status']) ?></span></h1>
<p class="muted"><?= e($user['name']) ?> · joined <?= e($user['created_at']) ?> · last login <?= e($user['last_login_at'] ?? 'never') ?></p>

<div class="grid-2 gap">
  <section class="panel">
    <h2>Plan</h2>
    <p>Current: <strong><?= e($plan['name']) ?></strong><?= $plan['plan_ends_at'] ? ' until ' . e($plan['plan_ends_at']) . ' UTC' : '' ?><?= !empty($plan['in_grace']) ? ' <span class="pill pill-pending">grace period</span>' : '' ?></p>
    <form method="post" action="/admin/users/<?= (int)$user['id'] ?>/plan">
      <?= csrf_field() ?>
      <div class="grid-2">
        <label>Plan <select name="plan_id"><?php foreach ($plans as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === (int)$plan['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></label>
        <label>Source <select name="source"><option value="manual">Manual</option><option value="trial">Trial</option></select></label>
        <label>Ends at (UTC, optional) <input type="datetime-local" name="ends_at"></label>
      </div>
      <button class="btn btn-primary">Assign plan</button>
    </form>
    <?php if ($planHistory): ?>
      <h3>History</h3>
      <table class="tbl small"><?php foreach ($planHistory as $h): ?><tr><td><?= e($h['name']) ?></td><td><?= e($h['source']) ?></td><td><?= e($h['status']) ?></td><td><?= e(substr($h['starts_at'], 0, 10)) ?> → <?= e($h['ends_at'] ? substr($h['ends_at'], 0, 10) : '∞') ?></td></tr><?php endforeach; ?></table>
    <?php endif; ?>
  </section>
  <section class="panel">
    <h2>Account actions</h2>
    <form method="post" action="/admin/users/<?= (int)$user['id'] ?>/status" class="inline-form">
      <?= csrf_field() ?>
      <?php if ($user['status'] === 'active'): ?>
        <input type="hidden" name="status" value="suspended">
        <label>Reason <input name="reason" maxlength="255"></label>
        <button class="btn btn-danger">Suspend user</button>
      <?php else: ?>
        <input type="hidden" name="status" value="active"><button class="btn">Unsuspend user</button>
      <?php endif; ?>
    </form>
    <?php if (!$user['deleted_at']): ?>
      <form method="post" action="/admin/users/<?= (int)$user['id'] ?>/impersonate" style="margin-top:12px">
        <?= csrf_field() ?>
        <button class="btn">Impersonate (audit-logged)</button>
      </form>
    <?php endif; ?>
  </section>
</div>

<section class="panel">
  <h2>Sites</h2>
  <table class="tbl">
    <?php foreach ($sites as $s): ?>
      <tr><td><a href="/admin/sites/<?= (int)$s['id'] ?>"><?= e($s['name']) ?></a> <span class="muted small">/<?= e($s['slug']) ?></span></td><td><span class="pill pill-<?= e($s['status']) ?>"><?= e($s['deleted_at'] ? 'deleted' : $s['status']) ?></span></td></tr>
    <?php endforeach; ?>
    <?php if (!$sites): ?><tr><td class="muted">No sites.</td></tr><?php endif; ?>
  </table>
</section>

<section class="panel">
  <h2>Active overrides</h2>
  <table class="tbl small">
    <thead><tr><th>Scope</th><th>Feature</th><th>Access</th><th>Limits</th><th>Expires</th><th>Note</th><th></th></tr></thead>
    <?php foreach ($overrides as $o): $expired = $o['expires_at'] && $o['expires_at'] <= now_sql(); ?>
      <tr<?= $expired ? ' class="muted"' : '' ?>>
        <td><?= e($o['scope'] === 'user' ? 'All sites' : 'Site: ' . $o['site_name']) ?></td>
        <td><?= e($o['feature_name']) ?></td>
        <td><?= $o['is_enabled'] ? 'ON' : 'OFF' ?></td>
        <td><code><?= e($o['limits'] ?? '') ?></code></td>
        <td><?= e($o['expires_at'] ?? '—') ?><?= $expired ? ' (expired)' : '' ?></td>
        <td><?= e($o['note']) ?></td>
        <td><form method="post" action="/admin/overrides/<?= (int)$o['id'] ?>/delete"><?= csrf_field() ?><input type="hidden" name="back" value="/admin/users/<?= (int)$user['id'] ?>"><button class="btn-sm btn-ghost danger">Remove</button></form></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$overrides): ?><tr><td colspan="7" class="muted">None — plan defaults apply.</td></tr><?php endif; ?>
  </table>
</section>

<?= partial('admin/_override_form', ['scope' => 'user', 'scopeId' => (int)$user['id'], 'features' => $features, 'back' => '/admin/users/' . $user['id'], 'heading' => 'Add user-level override (all their sites)']) ?>

<?php foreach ($resolved as $sid => $res): $s = array_values(array_filter($sites, fn($x) => (int)$x['id'] === (int)$sid))[0]; ?>
  <details class="panel">
    <summary><strong>Effective features — <?= e($s['name']) ?></strong></summary>
    <?= partial('admin/_resolved', ['res' => $res]) ?>
  </details>
<?php endforeach; ?>

<section class="panel">
  <h2>Recent activity</h2>
  <table class="tbl small"><?php foreach ($audit as $a): ?><tr><td><?= e($a['created_at']) ?></td><td><?= e($a['actor_type']) ?></td><td><?= e($a['action']) ?></td><td><code><?= e(mb_substr((string)$a['diff'], 0, 120)) ?></code></td></tr><?php endforeach; ?></table>
</section>

<?php if (($admin['role'] ?? '') === 'super' && $user['deleted_at'] === null): ?>
<section class="panel danger-zone" id="delete-account">
  <h2>Delete account</h2>
  <p class="small muted">Permanently removes this owner's sites, their items and every uploaded image, then closes the login. This cannot be undone. The action is recorded in the audit log.</p>
  <form method="post" action="/admin/users/<?= (int)$user['id'] ?>/delete" class="inline-form">
    <?= csrf_field() ?>
    <label>Reason (optional, for the audit log) <input name="reason" maxlength="200"></label>
    <label>Type <code>DELETE</code> to confirm <input name="confirm" autocomplete="off" required pattern="DELETE"></label>
    <button class="btn btn-danger" data-confirm="Permanently delete this account and all its sites?">Delete account</button>
  </form>
</section>
<?php endif; ?>
