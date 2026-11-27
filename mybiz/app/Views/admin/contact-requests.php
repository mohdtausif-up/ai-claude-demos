<h1>Contact requests</h1>
<p><?php foreach (['new' => 'New', 'contacted' => 'Contacted', 'closed' => 'Closed'] as $k => $l): ?><a class="btn-sm <?= $status === $k ? 'btn-primary' : '' ?>" href="?status=<?= e($k) ?>"><?= e($l) ?> (<?= (int)($counts[$k] ?? 0) ?>)</a> <?php endforeach; ?></p>
<div class="panel table-wrap">
  <table class="tbl small">
    <thead><tr><th>Ref</th><th>Name</th><th>Email</th><th>Business</th><th>Interest</th><th>Received</th></tr></thead>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="/admin/contact-requests/<?= (int)$r['id'] ?>"><?= e($r['ref']) ?></a></td>
        <td><?= e($r['name']) ?></td>
        <td><?= e($r['email']) ?></td>
        <td><?= e($r['business_name']) ?></td>
        <td><?= e(trim(($r['plan_key'] ?: '') . ' ' . ($r['feature_key'] ? '/ ' . $r['feature_key'] : ''))) ?></td>
        <td><?= e($r['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Nothing here.</td></tr><?php endif; ?>
  </table>
</div>
