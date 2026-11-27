<h1>Feature flags</h1>
<p class="muted">Staged rollout for new platform capabilities. <strong>percent</strong> buckets users deterministically (the same user always gets the same answer); <strong>users</strong> takes a list of user IDs.</p>
<?php $rows = $flags; $rows[] = ['key' => 'new', 'description' => '', 'mode' => 'off', 'percent' => 0, 'user_ids' => '[]']; ?>
<?php foreach ($rows as $f): $new = $f['key'] === 'new'; ?>
  <form method="post" action="/admin/flags/<?= e($f['key']) ?>" class="panel">
    <?= csrf_field() ?>
    <h2><?= $new ? 'New flag' : '<code>' . e($f['key']) . '</code>' ?></h2>
    <div class="grid-2">
      <?php if ($new): ?><label>Key <input name="key" required pattern="[a-z0-9_]+"></label><?php endif; ?>
      <label>Description <input name="description" value="<?= e($f['description']) ?>"></label>
      <label>Mode <select name="mode"><?php foreach (['off', 'all', 'percent', 'users'] as $m): ?><option <?= $f['mode'] === $m ? 'selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select></label>
      <label>Percent (for “percent”) <input type="number" min="0" max="100" name="percent" value="<?= (int)$f['percent'] ?>"></label>
      <label>User IDs (for “users”) <input name="user_ids" value="<?= e(implode(', ', (array)jdecode($f['user_ids']))) ?>"></label>
    </div>
    <button class="btn btn-primary">Save</button>
  </form>
<?php endforeach; ?>
