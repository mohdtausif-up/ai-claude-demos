<p><a class="small" href="/dashboard/support">← Support</a></p>
<h1>#<?= (int)$t['id'] ?> <?= e($t['subject']) ?> <span class="pill"><?= e($t['status']) ?></span></h1>
<div class="thread">
  <?php foreach ($messages as $m): ?>
    <div class="msg msg-<?= e($m['author_type']) ?>">
      <p class="small muted"><?= $m['author_type'] === 'admin' ? 'BizPage support' : 'You' ?> · <?= e($m['created_at']) ?> UTC</p>
      <p><?= nl2br(e($m['body'])) ?></p>
    </div>
  <?php endforeach; ?>
</div>
<form method="post" action="/dashboard/support/<?= (int)$t['id'] ?>" class="panel">
  <?= csrf_field() ?>
  <label>Reply <textarea name="body" rows="4" maxlength="5000"></textarea></label>
  <div class="form-actions"><button class="btn btn-primary">Send reply</button>
    <?php if ($t['status'] !== 'solved'): ?><button class="btn" name="solved" value="1">Mark as solved</button><?php endif; ?></div>
</form>
