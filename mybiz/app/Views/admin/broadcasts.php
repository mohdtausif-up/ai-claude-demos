<h1>Broadcasts</h1>
<form method="post" action="/admin/broadcasts" class="panel">
  <?= csrf_field() ?>
  <h2>New announcement to owners</h2>
  <label>Title <input name="title" maxlength="190" required></label>
  <label>Message <textarea name="body" rows="4" maxlength="2000" required></textarea></label>
  <div class="grid-2">
    <label>Link (internal path, optional) <input name="link" placeholder="/dashboard/billing"></label>
    <label>Plan <select name="plan"><option value="">All plans</option><?php foreach ($plans as $p): ?><option value="<?= e($p['key']) ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></label>
    <label>Business category <select name="category"><option value="">All categories</option><?php foreach ($categories as $c): ?><option value="<?= e($c['key']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
  </div>
  <label class="check-inline"><input type="checkbox" name="email" value="1"> Also send by email</label>
  <div class="form-actions">
    <button class="btn" name="dry_run" value="1">Count recipients</button>
    <button class="btn btn-primary" data-confirm="Send this announcement now?">Send</button>
  </div>
</form>
<section class="panel">
  <h2>Sent</h2>
  <table class="tbl small">
    <thead><tr><th>When</th><th>Title</th><th>Audience</th><th>Recipients</th><th>Email</th><th>By</th></tr></thead>
    <?php foreach ($rows as $r): $aud = (array)jdecode($r['audience']); ?>
      <tr><td><?= e($r['created_at']) ?></td><td><?= e($r['title']) ?></td><td><?= e(($aud['plan'] ?: 'all plans') . ' · ' . ($aud['category'] ?: 'all categories')) ?></td>
        <td class="num"><?= (int)$r['recipients'] ?></td><td><?= $r['send_email'] ? '✓' : '—' ?></td><td><?= e($r['sender']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
