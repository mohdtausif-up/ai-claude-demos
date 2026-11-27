<h1>Sponsored listings</h1>
<p class="muted">Owners request a Sponsored slot in the directory; it goes live when you approve it. Payment is arranged outside BizPage (price per month: <?= e($currency) ?> <?= number_format($price / 100, 2) ?>). Approved, in-window listings rank first in their category and city and show a “Sponsored” label.</p>

<section class="panel">
  <h2>Pending requests (<?= count($requests) ?>)</h2>
  <?php if (!$requests): ?><p class="empty">No pending requests.</p><?php else: ?>
    <table class="tbl small">
      <thead><tr><th>Site</th><th>City</th><th>Dates (UTC)</th><th>Amount due</th><th>Decision</th></tr></thead>
      <?php foreach ($requests as $r): ?>
        <tr>
          <td><a href="/admin/sites/<?= (int)$r['site_id'] ?>"><?= e($r['site_name']) ?></a> <span class="muted">/<?= e($r['slug']) ?></span></td>
          <td><?= e($r['city']) ?></td>
          <td><?= e(substr($r['starts_at'], 0, 10)) ?> → <?= e(substr($r['ends_at'], 0, 10)) ?></td>
          <td><?= e($r['currency']) ?> <?= number_format($r['amount_minor'] / 100, 2) ?></td>
          <td>
            <form method="post" action="/admin/sponsorships/<?= (int)$r['id'] ?>" class="inline">
              <?= csrf_field() ?>
              <input name="note" placeholder="Note to owner (optional)" aria-label="Note">
              <button name="action" value="approve" class="btn btn-primary btn-sm">Approve</button>
              <button name="action" value="reject" class="btn btn-sm">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>

<section class="panel">
  <h2>Live now and upcoming</h2>
  <?php if (!$current): ?><p class="empty">Nothing is sponsored right now.</p><?php else: ?>
    <table class="tbl small">
      <thead><tr><th>Site</th><th>City</th><th>Dates (UTC)</th><th>Note</th></tr></thead>
      <?php foreach ($current as $r): ?>
        <tr><td><?= e($r['site_name']) ?></td><td><?= e($r['city']) ?></td><td><?= e(substr($r['starts_at'], 0, 10)) ?> → <?= e(substr($r['ends_at'], 0, 10)) ?></td><td><?= e($r['note']) ?></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>

<section class="panel">
  <h2>Grant a window directly</h2>
  <form method="post" action="/admin/sponsorships" class="grid-2">
    <?= csrf_field() ?>
    <label>Site ID <input name="site_id" type="number" min="1" required></label>
    <label>Amount paid (<?= e($currency) ?>, optional) <input name="amount" type="number" min="0" step="0.01" value="0"></label>
    <label>Start date <input name="starts_at" type="date" required></label>
    <label>End date (exclusive) <input name="ends_at" type="date" required></label>
    <label>Note (for example “bank transfer INV-123”) <input name="note" maxlength="255"></label>
    <div><button class="btn btn-primary">Grant</button></div>
  </form>
</section>
