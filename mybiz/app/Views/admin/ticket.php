<p><a href="/admin/support" class="small">← Support desk</a></p>
<h1>#<?= (int)$t['id'] ?> <?= e($t['subject']) ?> <span class="pill"><?= e($t['status']) ?></span> <?= $t['priority'] === 'high' ? '<span class="pill pill-suspended">priority</span>' : '' ?></h1>
<p class="muted">From <a href="/admin/users/<?= (int)$t['user_id'] ?>"><?= e($t['email']) ?></a><?= $t['site_id'] ? ' · <a href="/admin/sites/' . (int)$t['site_id'] . '">site #' . (int)$t['site_id'] . '</a>' : '' ?></p>
<div class="thread">
  <?php foreach ($messages as $m): ?>
    <div class="msg msg-<?= e($m['author_type']) ?>"><p class="small muted"><?= $m['author_type'] === 'admin' ? e($m['admin_email']) : 'Owner' ?> · <?= e($m['created_at']) ?></p><p><?= nl2br(e($m['body'])) ?></p></div>
  <?php endforeach; ?>
</div>
<form method="post" action="/admin/support/<?= (int)$t['id'] ?>" class="panel">
  <?= csrf_field() ?>
  <label>Reply (the owner is notified in-app and by email) <textarea name="body" rows="5"></textarea></label>
  <div class="form-actions">
    <label>Then set status <select name="status"><option value="waiting">Waiting on owner</option><option value="solved">Solved</option><option value="open">Open</option></select></label>
    <button class="btn btn-primary">Send</button>
  </div>
</form>
