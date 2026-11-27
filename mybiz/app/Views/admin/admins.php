<h1>Admin team</h1>
<p class="muted">Roles: <?php foreach ($roles as $k => $d): ?><span class="pill"><?= e($d) ?></span> <?php endforeach; ?></p>
<div class="panel table-wrap">
  <table class="tbl small">
    <thead><tr><th>Admin</th><th>Role</th><th>2FA</th><th>Status</th><th>Last login</th><th></th></tr></thead>
    <?php foreach ($admins as $a): ?>
      <tr>
        <td><strong><?= e($a['email']) ?></strong><span class="d-block muted"><?= e($a['name']) ?></span></td>
        <td>
          <form method="post" action="/admin/admins/<?= (int)$a['id'] ?>" class="inline-form"><?= csrf_field() ?>
            <select name="role" aria-label="Role"><?php foreach ($roles as $k => $d): ?><option value="<?= $k ?>" <?= $a['role'] === $k ? 'selected' : '' ?>><?= e(ucfirst($k)) ?></option><?php endforeach; ?></select>
            <button class="btn-sm" name="action" value="save">Save</button>
          </form>
        </td>
        <td><?= $a['has_totp'] ? '✓ on' : '—' ?></td>
        <td><span class="pill pill-<?= $a['status'] === 'active' ? 'active' : 'suspended' ?>"><?= e($a['status']) ?></span></td>
        <td><?= e($a['last_login_at'] ?? 'never') ?></td>
        <td>
          <form method="post" action="/admin/admins/<?= (int)$a['id'] ?>" class="inline-form"><?= csrf_field() ?>
            <?php if ($a['status'] === 'active'): ?><button class="btn-sm btn-ghost danger" name="action" value="disable" data-confirm="Disable this admin?">Disable</button><?php else: ?><button class="btn-sm" name="action" value="enable">Enable</button><?php endif; ?>
            <?php if ($a['has_totp']): ?><button class="btn-sm btn-ghost" name="action" value="reset_totp" data-confirm="Reset this admin's 2FA?">Reset 2FA</button><?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<form method="post" action="/admin/admins/new" class="panel">
  <?= csrf_field() ?>
  <h2>Add admin</h2>
  <div class="grid-2">
    <label>Email <input type="email" name="email" required></label>
    <label>Name <input name="name"></label>
    <label>Role <select name="role"><?php foreach ($roles as $k => $d): ?><option value="<?= $k ?>" <?= $k === 'support' ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select></label>
    <label>Temporary password (12+ chars) <input type="password" name="password" minlength="12" required autocomplete="new-password"></label>
  </div>
  <button class="btn btn-primary">Create admin</button>
</form>
