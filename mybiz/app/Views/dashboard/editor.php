<?php
use App\Services\Sites;
/** @var array $site @var array $tabs @var string $tab */
$publicUrl = Sites::publicUrl($site);
?>
<div class="editor" id="editor"
     data-site-id="<?= (int)$site['id'] ?>" data-updated-at="<?= e($site['updated_at']) ?>"
     data-slug="<?= e($site['slug']) ?>" data-public-url="<?= e($publicUrl) ?>" data-preview-url="<?= e($previewUrl) ?>">
  <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
  <?php if (($site['_role'] ?? 'owner') !== 'owner'): ?>
    <div class="alert">You're working on this site as <strong><?= e($site['_role']) ?></strong>.<?= $site['_role'] === 'viewer' ? ' You can look around but not make changes.' : '' ?><?= $site['_role'] === 'moderator' ? ' You can manage reviews, fan posts, enquiries and bookings.' : '' ?></div>
  <?php endif; ?>

  <div class="editor-head">
    <div>
      <a class="small muted" href="/dashboard">← My sites</a>
      <h1><?= e($site['name']) ?> <span class="pill pill-<?= e($site['status']) ?>" data-status-pill><?= e(t('status.' . $site['status'])) ?></span></h1>
      <a class="small" href="<?= e($publicUrl) ?>" target="_blank" rel="noopener"><?= e(preg_replace('#^https?://#', '', $publicUrl)) ?></a>
    </div>
    <div class="editor-head-actions">
      <a class="btn" href="<?= e($previewUrl) ?>" target="_blank" rel="noopener"><?= icon('eye') ?> Preview</a>
      <?php if ($site['status'] === 'suspended'): ?>
        <span class="alert alert-err small">Suspended by BizPage<?= $site['status_reason'] ? ': ' . e($site['status_reason']) : '' ?></span>
      <?php elseif ($site['status'] === 'published'): ?>
        <button class="btn" data-set-status="unpublished">Take offline</button>
      <?php else: ?>
        <button class="btn btn-primary" data-set-status="published">Publish</button>
      <?php endif; ?>
    </div>
  </div>

  <div class="editor-body">
    <nav class="editor-tabs" aria-label="Editor sections">
      <?php foreach ($tabs as $key => [$label, $ico, $status]): ?>
        <a href="?tab=<?= e($key) ?>" class="<?= $key === $tab ? 'is-active' : '' ?><?= $status !== 'on' ? ' is-locked' : '' ?>" <?= $key === $tab ? 'aria-current="page"' : '' ?>>
          <?= icon($ico) ?><span><?= e($label) ?></span><?= $status !== 'on' ? icon('lock', 'ico ico-end') : '' ?>
        </a>
      <?php endforeach; ?>
      <div class="side-widget">
        <h3>Page completeness</h3>
        <div class="progress"><span style="width: <?= (int)$checklist['percent'] ?>%"></span></div>
        <p class="small"><?= (int)$checklist['percent'] ?>% complete</p>
        <ul class="checklist">
          <?php foreach ($checklist['items'] as $it): ?>
            <li class="<?= $it['done'] ? 'done' : '' ?>"><a href="<?= e($it['href']) ?>"><?= $it['done'] ? '✓' : '○' ?> <?= e($it['label']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="side-widget">
        <h3>Plan & usage</h3>
        <?php foreach ($usage as $u): $lim = (int)$u['limit']; $pct = $lim > 0 ? min(100, (int)round($u['used'] / $lim * 100)) : 0; ?>
          <div class="usage-row">
            <span><?= e($u['label']) ?></span><span><?= (int)$u['used'] ?> / <?= $lim === -1 ? '∞' : $lim ?></span>
            <?php if ($lim > 0): ?><div class="progress<?= $pct >= 90 ? ' is-warn' : '' ?>"><span style="width: <?= $pct ?>%"></span></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <a class="btn-sm" href="<?= e(\App\Services\ContactRequests::ctaUrl()) ?>">Contact us</a>
      </div>
    </nav>

    <section class="editor-main">
      <?php
      $tabFile = APP_PATH . '/Views/dashboard/tabs/' . $tab . '.php';
      if (isset($feature)) {
          $st = $featureEnt['status'];
          if ($st !== 'on') {
              echo partial('dashboard/tabs/locked', ['label' => $tabs[$tab][0], 'status' => $st, 'feature' => $feature]);
          }
          if ($st === 'on' || $st === 'locked' || $st === 'off') {
              if (\App\Services\FeatureRegistry::hasFile($tab, 'admin.php')) {
                  if ($st === 'on') {
                      $ent = $featureEnt;
                      require \App\Services\FeatureRegistry::path($tab, 'admin.php');
                  }
              } else {
                  echo partial('dashboard/tabs/collections', get_defined_vars());
              }
          }
          if ($featureEnt['source'] === 'site_override' || $featureEnt['source'] === 'user_override') {
              echo '<p class="small muted">' . ($featureEnt['expires_at'] ? 'Trial access until ' . e(substr($featureEnt['expires_at'], 0, 10)) . '.' : 'Enabled for you by BizPage.') . '</p>';
          }
      } elseif ($tab === 'analytics' && ($ent['analytics']['status'] ?? '') !== 'on') {
          echo partial('dashboard/tabs/locked', ['label' => 'Analytics', 'status' => $ent['analytics']['status'] ?? 'locked', 'feature' => ['name' => 'Analytics']]);
      } elseif (is_file($tabFile)) {
          echo partial('dashboard/tabs/' . $tab, get_defined_vars());
      }
      ?>
    </section>

    <aside class="editor-preview" aria-label="Live preview">
      <div class="preview-toolbar">
        <span class="small muted">Live preview</span>
        <div class="seg">
          <button type="button" class="is-active" data-preview-mode="mobile" aria-pressed="true">Mobile</button>
          <button type="button" data-preview-mode="desktop" aria-pressed="false">Desktop</button>
        </div>
        <button type="button" class="btn-sm btn-ghost" data-preview-reload aria-label="Reload preview">↻</button>
      </div>
      <div class="preview-frame-wrap is-mobile"><iframe src="<?= e($previewUrl) ?>" title="Page preview" data-preview-frame loading="lazy"></iframe></div>
    </aside>
  </div>
</div>
