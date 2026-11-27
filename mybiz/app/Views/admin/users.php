<h1>Users <span class="muted small"><?= (int)$total ?></span></h1>
<form class="search-bar" method="get">
  <input name="q" value="<?= e($q) ?>" placeholder="Search email or name" aria-label="Search">
  <select name="status" aria-label="Status">
    <option value="">All</option>
    <?php foreach (['active', 'suspended', 'deleted'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?>
  </select>
  <button class="btn">Search</button>
</form>
<div class="panel table-wrap">
  <table class="tbl">
    <thead><tr><th>User</th><th>Plan</th><th>Sites</th><th>Status</th><th>Last login</th><th>Joined</th></tr></thead>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><a href="/admin/users/<?= (int)$u['id'] ?>"><?= e($u['email']) ?></a><span class="d-block small muted"><?= e($u['name']) ?></span></td>
        <td><?= e($u['plan']) ?></td>
        <td class="num"><?= (int)$u['sites'] ?></td>
        <td><span class="pill pill-<?= $u['deleted_at'] ? 'suspended' : e($u['status']) ?>"><?= $u['deleted_at'] ? 'deleted' : e($u['status']) ?></span></td>
        <td class="small"><?= e($u['last_login_at'] ?? '—') ?></td>
        <td class="small"><?= e(substr($u['created_at'], 0, 10)) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="6" class="muted">No users found.</td></tr><?php endif; ?>
  </table>
</div>
<?php if ($total > 50): ?>
  <p><?php if ($page > 1): ?><a href="?<?= e(http_build_query(['q' => $q, 'status' => $status, 'page' => $page - 1])) ?>">← Prev</a><?php endif; ?>
     <?php if ($page * 50 < $total): ?> <a href="?<?= e(http_build_query(['q' => $q, 'status' => $status, 'page' => $page + 1])) ?>">Next →</a><?php endif; ?></p>
<?php endif; ?>
