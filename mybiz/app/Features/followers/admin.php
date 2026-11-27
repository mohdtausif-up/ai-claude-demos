<?php
use App\Core\DB;
use App\Services\Followers;
/** @var array $site @var array $ent */
$counts = array_column(DB::all('SELECT status, COUNT(*) n FROM subscribers WHERE site_id = ? GROUP BY status', [$site['id']]), 'n', 'status');
$quota = Followers::quota($site);
$sent = Followers::sentThisMonth((int)$site['id']);
$campaigns = DB::all('SELECT * FROM campaigns WHERE site_id = ? ORDER BY id DESC LIMIT 20', [$site['id']]);
$recent = DB::all('SELECT email, name, status, created_at FROM subscribers WHERE site_id = ? ORDER BY id DESC LIMIT 20', [$site['id']]);
?>
<div class="panel">
  <div class="collection-head">
    <h2>Followers</h2>
    <a class="btn-sm" href="/dashboard/sites/<?= (int)$site['id'] ?>/followers.csv">Export CSV</a>
  </div>
  <div class="stat-tiles">
    <div class="stat"><span class="stat-num"><?= (int)($counts['confirmed'] ?? 0) ?></span><span class="stat-label">Confirmed followers</span></div>
    <div class="stat"><span class="stat-num"><?= (int)($counts['pending'] ?? 0) ?></span><span class="stat-label">Awaiting email confirmation</span></div>
    <div class="stat"><span class="stat-num"><?= (int)$sent ?> / <?= $quota === -1 ? '∞' : (int)$quota ?></span><span class="stat-label">Emails sent this month</span></div>
  </div>
  <p class="small muted">A “Follow” button appears on your page. Followers automatically get a daily digest when you add new offers or events.</p>
  <?php if ($recent): ?>
    <table class="tbl small"><?php foreach ($recent as $r): ?><tr><td><?= e($r['email']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['status']) ?></td><td><?= e(substr($r['created_at'], 0, 10)) ?></td></tr><?php endforeach; ?></table>
  <?php endif; ?>
</div>
<form class="panel" data-campaign-form>
  <h2>Send a newsletter</h2>
  <label>Subject <input name="subject" maxlength="150" required placeholder="Our new monsoon menu is here 🌧"></label>
  <label>Message <textarea name="body" rows="6" maxlength="5000" required></textarea></label>
  <label>Link (optional) <input type="url" name="link" placeholder="<?= e(\App\Services\Sites::publicUrl($site)) ?>"></label>
  <div class="form-actions"><button class="btn btn-primary" data-confirm="Send this email to all confirmed followers?">Send to <?= (int)($counts['confirmed'] ?? 0) ?> followers</button><span class="form-msg" role="status"></span></div>
</form>
<?php if ($campaigns): ?>
  <div class="panel">
    <h2>Sent</h2>
    <table class="tbl small"><?php foreach ($campaigns as $cmp): ?><tr><td><?= e($cmp['sent_at'] ?? $cmp['created_at']) ?></td><td><?= e($cmp['subject']) ?></td><td class="num"><?= (int)$cmp['recipients'] ?></td></tr><?php endforeach; ?></table>
  </div>
<?php endif; ?>
