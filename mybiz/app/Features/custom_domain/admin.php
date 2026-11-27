<?php
use App\Core\DB;
use App\Services\Domains;
/** @var array $site @var array $ent */
$domains = DB::all('SELECT * FROM domains WHERE site_id = ? ORDER BY id', [$site['id']]);
$isOwner = ($site['_role'] ?? 'owner') === 'owner';
$pill = ['pending' => 'pending', 'active' => 'active', 'failed' => 'suspended', 'disabled' => 'unpublished'];
?>
<div class="panel">
  <h2>Custom domain</h2>
  <p class="muted small">Point your own domain at BizPage. Once DNS is verified, your page is served at your domain with a free SSL certificate, and your BizPage link redirects there.</p>
  <?php foreach ($domains as $d): ?>
    <div class="review-admin" data-domain-id="<?= (int)$d['id'] ?>">
      <div class="ra-head"><strong><?= e($d['hostname']) ?></strong><span class="pill pill-<?= e($pill[$d['status']]) ?>"><?= e($d['status']) ?></span>
        <?php if ($d['last_check_at']): ?><span class="muted small">checked <?= e($d['last_check_at']) ?> UTC</span><?php endif; ?></div>
      <?php if ($d['status'] !== 'active'): ?>
        <p class="small">Add <strong>one</strong> of these DNS records at your domain provider:</p>
        <table class="tbl small dns">
          <tr><th>Type</th><th>Name</th><th>Value</th></tr>
          <tr><td>CNAME</td><td><code><?= e($d['hostname']) ?></code></td><td><code><?= e(Domains::cnameTarget()) ?></code></td></tr>
          <tr><td>TXT</td><td><code>_bizpage.<?= e($d['hostname']) ?></code></td><td><code>bizpage-verify=<?= e($d['verify_token']) ?></code></td></tr>
        </table>
        <?php if ($d['error']): ?><p class="small field-err"><?= e($d['error']) ?></p><?php endif; ?>
      <?php else: ?>
        <p class="small">✓ Live at <a href="https://<?= e($d['hostname']) ?>/" target="_blank" rel="noopener">https://<?= e($d['hostname']) ?></a></p>
      <?php endif; ?>
      <?php if ($isOwner): ?>
        <div class="ra-actions">
          <button type="button" class="btn-sm" data-domain-verify>Check DNS now</button>
          <button type="button" class="btn-sm btn-ghost danger" data-domain-remove>Remove</button>
        </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($isOwner): ?>
    <form class="inline-form" data-domain-add>
      <label>Domain <input name="hostname" placeholder="www.mycafe.com" required></label>
      <button class="btn btn-primary">Connect domain</button>
      <span class="form-msg" role="status"></span>
    </form>
    <p class="small muted">Tip: use a <code>www.</code> subdomain with a CNAME. For a bare domain (mycafe.com) use your provider's ALIAS/ANAME record, or forward it to www.</p>
  <?php endif; ?>
</div>
