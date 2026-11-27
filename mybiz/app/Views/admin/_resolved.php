<?php /** @var array $res resolved entitlements for one site */ ?>
<div class="table-wrap">
  <table class="tbl small">
    <thead><tr><th>Feature</th><th>Status</th><th>Source</th><th>Limits</th><th>Expires</th></tr></thead>
    <?php foreach ($res as $key => $r): ?>
      <tr>
        <td><?= e($r['feature']['name']) ?></td>
        <td><span class="pill pill-<?= $r['status'] === 'on' ? 'active' : ($r['status'] === 'locked' ? 'locked' : 'suspended') ?>"><?= e($r['status']) ?></span></td>
        <td><?= e(str_replace('_', ' ', $r['source'])) ?></td>
        <td><code><?= e(jencode((object)$r['limits'])) ?></code></td>
        <td><?= e($r['expires_at'] ?? '') ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
