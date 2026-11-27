<h1>Support desk</h1>
<p><?php foreach (['open' => 'Open', 'waiting' => 'Waiting on owner', 'solved' => 'Solved'] as $k => $l): ?><a class="btn-sm <?= $status === $k ? 'btn-primary' : '' ?>" href="?status=<?= $k ?>"><?= $l ?> (<?= (int)($counts[$k] ?? 0) ?>)</a> <?php endforeach; ?>
  · <a class="btn-sm" href="/admin/help">Help-centre articles</a></p>
<div class="panel table-wrap">
  <table class="tbl small">
    <thead><tr><th>#</th><th>Subject</th><th>Owner</th><th>Priority</th><th>Messages</th><th>Updated</th></tr></thead>
    <?php foreach ($tickets as $t): ?>
      <tr><td><?= (int)$t['id'] ?></td><td><a href="/admin/support/<?= (int)$t['id'] ?>"><?= e($t['subject']) ?></a></td><td><?= e($t['email']) ?></td>
        <td><?= $t['priority'] === 'high' ? '<span class="pill pill-suspended">high</span>' : 'normal' ?></td><td class="num"><?= (int)$t['msgs'] ?></td><td><?= e($t['updated_at']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$tickets): ?><tr><td colspan="6" class="muted">Nothing here.</td></tr><?php endif; ?>
  </table>
</div>
