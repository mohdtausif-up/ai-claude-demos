<?php
use App\Services\Entitlements;
use App\Services\Sites;
$maxSites = $plan['limits']['sites'] ?? 1;
$owned = count(array_filter($sites, fn($s) => $s['_role'] === 'owner'));
$canCreate = Entitlements::withinLimit($owned, $maxSites);
?>
<?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
<div class="page-head">
  <div>
    <h1>My sites</h1>
    <p class="muted">Plan: <strong><?= e($plan['name']) ?></strong><?= $plan['plan_ends_at'] ? ' · until ' . e(substr($plan['plan_ends_at'], 0, 10)) : '' ?>
      · <?= $owned ?> / <?= e((int)$maxSites === -1 ? '∞' : $maxSites) ?> sites
      · <?= e(round($storageUsed / 1048576, 1)) ?> MB of <?= e($plan['limits']['storage_mb'] ?? 50) ?> MB used</p>
    <?php if (!empty($plan['in_grace'])): ?><div class="alert alert-warn">Your <?= e($plan['name']) ?> plan has expired. You're in a 7-day grace period — renew to keep premium features.</div><?php endif; ?>
  </div>
  <?php if ($canCreate): ?>
    <a class="btn btn-primary" href="/dashboard/new">+ New site</a>
  <?php else: ?>
    <a class="btn" href="<?= e(\App\Services\ContactRequests::ctaUrl('', 'sites')) ?>" title="Site limit reached"><?= icon('lock') ?> Contact us for more sites</a>
  <?php endif; ?>
</div>

<?php if (!$sites): ?>
  <div class="empty-state">
    <h2>Let's create your first page</h2>
    <p>It takes about 5 minutes. You can change everything later.</p>
    <a class="btn btn-primary btn-lg" href="/dashboard/new">Create my page</a>
  </div>
<?php endif; ?>

<?php if ($agency && $sites): ?>
  <p class="inline-checks">
    <a class="btn-sm <?= $view !== 'table' ? 'btn-primary' : '' ?>" href="/dashboard">Cards</a>
    <a class="btn-sm <?= $view === 'table' ? 'btn-primary' : '' ?>" href="/dashboard?view=table">Agency view</a>
  </p>
<?php endif; ?>
<?php if ($agency && $view === 'table'): ?>
  <div class="panel table-wrap">
    <table class="tbl small agency">
      <thead><tr><th>Site</th><th>Role</th><th>Status</th><th class="num">Views 30d</th><th class="num">Open enquiries</th><th class="num">Bookings to confirm</th><th class="num">Reviews to approve</th><th class="num">Complete</th><th></th></tr></thead>
      <?php foreach ($sites as $s): ?>
        <tr>
          <td><a href="/dashboard/sites/<?= (int)$s['id'] ?>"><strong><?= e($s['name']) ?></strong></a><span class="d-block muted">/<?= e($s['slug']) ?> · <?= e($s['category_name']) ?></span></td>
          <td><?= e($s['_role']) ?></td>
          <td><span class="pill pill-<?= e($s['status']) ?>"><?= e(t('status.' . $s['status'])) ?></span></td>
          <td class="num"><?= (int)$s['views'] ?></td>
          <td class="num"><?= (int)$s['open_leads'] ?></td>
          <td class="num"><?= (int)$s['pending_bookings'] ?></td>
          <td class="num"><?= (int)$s['pending_reviews'] ?></td>
          <td class="num"><?= (int)$s['checklist']['percent'] ?>%</td>
          <td class="nowrap"><a class="btn-sm" href="/dashboard/sites/<?= (int)$s['id'] ?>">Edit</a> <a class="btn-sm" href="/dashboard/sites/<?= (int)$s['id'] ?>?tab=crm">Inbox</a></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php else: ?>
<div class="site-list">
  <?php foreach ($sites as $s): ?>
    <article class="site-card">
      <div class="site-card-head">
        <?php if ($s['logo']): ?><img src="<?= e($s['logo']) ?>" alt="" class="site-logo"><?php else: ?><span class="site-logo site-logo-ph"><?= e(mb_substr($s['name'], 0, 1)) ?></span><?php endif; ?>
        <div>
          <h2><a href="/dashboard/sites/<?= (int)$s['id'] ?>"><?= e($s['name']) ?></a><?= $s['_role'] !== 'owner' ? ' <span class="pill">' . e(ucfirst($s['_role'])) . '</span>' : '' ?></h2>
          <p class="muted small"><?= e($s['category_name']) ?> · <a href="<?= e(Sites::publicUrl($s)) ?>" target="_blank" rel="noopener"><?= e(parse_url(app_url(), PHP_URL_HOST)) ?>/<?= e($s['slug']) ?></a></p>
        </div>
        <span class="pill pill-<?= e($s['status']) ?>"><?= e(t('status.' . $s['status'])) ?></span>
      </div>
      <div class="site-card-stats">
        <div><strong><?= (int)$s['views'] ?></strong><span>views (30 days)</span></div>
        <div>
          <strong><?= (int)$s['checklist']['percent'] ?>%</strong><span>complete</span>
          <div class="progress"><span style="width: <?= (int)$s['checklist']['percent'] ?>%"></span></div>
        </div>
      </div>
      <?php if ($s['status'] === 'suspended'): ?><p class="alert alert-err small">Suspended by BizPage<?= $s['status_reason'] ? ': ' . e($s['status_reason']) : '' ?></p><?php endif; ?>
      <div class="site-card-actions">
        <a class="btn-sm" href="/dashboard/sites/<?= (int)$s['id'] ?>">Edit</a>
        <a class="btn-sm" href="<?= e($s['status'] === 'published' ? '/' . $s['slug'] : Sites::previewUrl($s)) ?>" target="_blank" rel="noopener"><?= $s['status'] === 'published' ? 'View' : 'Preview' ?></a>
        <a class="btn-sm" href="/dashboard/sites/<?= (int)$s['id'] ?>?tab=share">Share & QR</a>
        <a class="btn-sm" href="/dashboard/sites/<?= (int)$s['id'] ?>?tab=analytics">Analytics</a>
        <?php if ($s['live'] !== null): ?>
          <button type="button" class="btn-sm <?= $s['live'] ? 'btn-primary' : '' ?>" data-live-toggle="<?= (int)$s['id'] ?>" data-on="<?= $s['live'] ? '1' : '0' ?>"
            title="<?= e($s['live_text'] ?: 'Set a live status first') ?>"><?= $s['live'] ? '🔴 Live: on' : '⚪ Live status' ?></button>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
