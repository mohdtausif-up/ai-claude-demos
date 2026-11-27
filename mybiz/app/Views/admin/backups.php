<h1>Backups & data export</h1>
<section class="panel">
  <div class="collection-head">
    <h2>Database backups</h2>
    <form method="post" action="/admin/backups/run"><?= csrf_field() ?><button class="btn btn-primary">Run backup now</button></form>
  </div>
  <?php $last = $backups[0] ?? null; ?>
  <p class="<?= $last && $last['mtime'] > time() - 26 * 3600 ? '' : 'alert alert-warn' ?>">
    Last backup: <?= $last ? e(gmdate('Y-m-d H:i', $last['mtime'])) . ' UTC (' . e(round((time() - $last['mtime']) / 3600, 1)) . ' h ago)' : 'never' ?>.
    Schedule <code>php bin/backup.php</code> daily; the newest <?= (int)$keep ?> are kept in <code>storage/backups</code>. Copy them offsite weekly.
  </p>
  <table class="tbl small">
    <?php foreach ($backups as $b): ?>
      <tr><td><?= e($b['name']) ?></td><td class="num"><?= e(round($b['size'] / 1024)) ?> KB</td><td><?= e(gmdate('Y-m-d H:i', $b['mtime'])) ?> UTC</td>
        <td><a class="btn-sm" href="/admin/backups/<?= e($b['name']) ?>">Download</a></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<form method="post" action="/admin/backups/export" class="panel inline-form">
  <?= csrf_field() ?>
  <h2 style="width:100%">Export a user's data (GDPR)</h2>
  <label>Owner email <input type="email" name="email" required></label>
  <button class="btn">Download JSON</button>
</form>
