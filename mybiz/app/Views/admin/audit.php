<h1>Audit log</h1>
<form class="search-bar" method="get"><input name="q" value="<?= e($q) ?>" placeholder="Filter by action or entity" aria-label="Filter"><button class="btn">Filter</button></form>
<div class="panel table-wrap">
  <table class="tbl small">
    <thead><tr><th>When (UTC)</th><th>Actor</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
    <?php foreach ($rows as $a): ?>
      <tr>
        <td><?= e($a['created_at']) ?></td>
        <td><?= e($a['actor_type']) ?><?= $a['admin_email'] ? ': ' . e($a['admin_email']) : ($a['actor_id'] ? ' #' . (int)$a['actor_id'] : '') ?></td>
        <td><?= e($a['action']) ?></td>
        <td><?= e($a['entity']) ?><?= $a['entity_id'] ? ' #' . (int)$a['entity_id'] : '' ?></td>
        <td><code><?= e(mb_substr((string)$a['diff'], 0, 200)) ?></code></td>
        <td><?= e($a['ip']) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
