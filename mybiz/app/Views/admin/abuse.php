<div class="collection-head">
  <h1>Abuse detection</h1>
  <form method="post" action="/admin/abuse/run"><?= csrf_field() ?><button class="btn">Scan recently changed sites now</button></form>
</div>
<p class="muted">Sites scoring ≥ <?= (int)$threshold ?> are automatically sent to the <a href="/admin/reports">moderation queue</a>. The scan runs with <code>bin/cron.php</code>.</p>
<div class="panel table-wrap">
  <table class="tbl small">
    <thead><tr><th>Risk</th><th>Site</th><th>Owner</th><th>Status</th><th>Updated</th></tr></thead>
    <?php foreach ($sites as $s): ?>
      <tr><td><span class="pill pill-<?= $s['abuse_score'] >= $threshold ? 'suspended' : ($s['abuse_score'] >= 30 ? 'pending' : 'unpublished') ?>"><?= (int)$s['abuse_score'] ?></span></td>
        <td><a href="/admin/sites/<?= (int)$s['id'] ?>"><?= e($s['name']) ?></a> <span class="muted">/<?= e($s['slug']) ?></span></td><td><?= e($s['email']) ?></td>
        <td><?= e($s['status']) ?></td><td><?= e($s['updated_at']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$sites): ?><tr><td colspan="5" class="muted">No risky sites detected.</td></tr><?php endif; ?>
  </table>
</div>
<form method="post" action="/admin/abuse/settings" class="panel">
  <?= csrf_field() ?>
  <h2>Word lists</h2>
  <div class="grid-2">
    <label>Extra banned phrases (one per line; built-in scam phrases always apply) <textarea name="banned_words" rows="6"><?= e(implode("\n", $words)) ?></textarea></label>
    <label>Protected brand names (pages using them are flagged for impersonation review) <textarea name="protected_brands" rows="6"><?= e(implode("\n", $brands)) ?></textarea></label>
  </div>
  <button class="btn btn-primary">Save lists</button>
</form>
