<h1>Invite & earn</h1>
<section class="panel">
  <h2>Get <?= (int)$days ?> days of Premium for every business you invite</h2>
  <p class="muted">Share your link with other business owners. When they create and publish their BizPage, you get <?= (int)$days ?> free days of Premium (added on top of any plan you have).</p>
  <div class="copy-row">
    <input readonly value="<?= e($link) ?>" aria-label="Your invite link" data-copy-source>
    <button type="button" class="btn btn-primary" data-copy-btn>Copy link</button>
  </div>
  <div class="share-buttons">
    <a class="btn" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode("I made a free website for my business in 10 minutes with BizPage. Try it: $link") ?>">Share on WhatsApp</a>
  </div>
</section>
<section class="panel">
  <h2>Your invites</h2>
  <?php if (!$rows): ?><p class="empty">No one has joined with your link yet.</p><?php else: ?>
    <table class="tbl small">
      <thead><tr><th>Business owner</th><th>Joined</th><th>Status</th></tr></thead>
      <?php foreach ($rows as $r): ?>
        <tr><td><?= e($r['name'] ?: '—') ?></td><td><?= e(substr($r['created_at'], 0, 10)) ?></td>
          <td><?= $r['status'] === 'rewarded' ? '<span class="pill pill-active">+' . (int)$r['reward_days'] . ' days earned</span>' : ($r['status'] === 'pending' ? '<span class="pill pill-pending">Waiting for them to publish</span>' : '<span class="pill">Not eligible</span>') ?></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
  <p class="small muted">Rewards are limited to 12 per year. Invites from the same company domain don't count.</p>
</section>
