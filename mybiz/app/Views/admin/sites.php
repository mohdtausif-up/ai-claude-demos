<h1>Sites</h1>
<form class="search-bar" method="get">
  <input name="q" value="<?= e($q) ?>" placeholder="Name, link or owner email" aria-label="Search">
  <select name="status" aria-label="Status"><option value="">All statuses</option>
    <?php foreach (\App\Services\Sites::STATUSES as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?>
  </select>
  <button class="btn">Search</button>
</form>
<div class="panel table-wrap">
  <table class="tbl">
    <thead><tr><th>Site</th><th>Owner</th><th>Category</th><th>Status</th><th>Updated</th></tr></thead>
    <?php foreach ($sites as $s): ?>
      <tr>
        <td><a href="/admin/sites/<?= (int)$s['id'] ?>"><?= e($s['name']) ?></a><span class="d-block small muted">/<?= e($s['slug']) ?></span></td>
        <td><a href="/admin/users/<?= (int)$s['user_id'] ?>"><?= e($s['email']) ?></a></td>
        <td><?= e($s['category']) ?></td>
        <td><span class="pill pill-<?= e($s['status']) ?>"><?= e($s['status']) ?></span></td>
        <td class="small"><?= e($s['updated_at']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$sites): ?><tr><td colspan="5" class="muted">No sites found.</td></tr><?php endif; ?>
  </table>
</div>
