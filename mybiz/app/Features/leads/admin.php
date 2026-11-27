<?php
use App\Core\DB;
use App\Services\Sites;
/** @var array $site @var array $ent */
$cfg = Sites::featureConfig($site, 'leads');
$custom = !empty($ent['limits']['custom_fields']);
$export = !empty($ent['limits']['export']);
$limit = (int)($ent['limits']['per_month'] ?? 20);
$used = (int)DB::value("SELECT COUNT(*) FROM leads WHERE site_id = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$site['id']]);
$status = in_array($_GET['status'] ?? '', ['new', 'contacted', 'won', 'closed'], true) ? $_GET['status'] : '';
$leads = DB::all('SELECT * FROM leads WHERE site_id = ?' . ($status ? ' AND status = ?' : '') . ' ORDER BY id DESC LIMIT 300', $status ? [$site['id'], $status] : [$site['id']]);
$fieldsText = implode("\n", array_map(fn($f) => trim(($f['label'] ?? '') . ' | ' . ($f['type'] ?? 'text') . ' | ' . (!empty($f['required']) ? 'required' : 'optional') . (!empty($f['options']) ? ' | ' . implode(', ', $f['options']) : '')), (array)($cfg['fields'] ?? [])));
?>
<div class="panel">
  <div class="collection-head">
    <h2>Enquiries inbox</h2>
    <span class="muted small">This month: <?= $used ?> / <?= $limit === -1 ? '∞' : $limit ?></span>
    <?php if ($export): ?><a class="btn-sm" href="/dashboard/sites/<?= (int)$site['id'] ?>/leads.csv">Export CSV</a><?php else: ?><span class="pill pill-locked"><?= icon('lock') ?> CSV export: Premium</span><?php endif; ?>
  </div>
  <p class="inline-checks">
    <?php foreach (['' => 'All', 'new' => 'New', 'contacted' => 'Contacted', 'won' => 'Won', 'closed' => 'Closed'] as $k => $l): ?>
      <a class="btn-sm <?= $status === $k ? 'btn-primary' : '' ?>" href="?tab=leads&status=<?= e($k) ?>"><?= e($l) ?></a>
    <?php endforeach; ?>
  </p>
  <?php if (!$leads): ?><p class="empty">No enquiries yet.</p><?php endif; ?>
  <?php foreach ($leads as $l): $d = (array)jdecode($l['data']); $wa = preg_replace('/\D+/', '', $l['phone']); ?>
    <div class="review-admin status-<?= $l['status'] === 'new' ? 'pending' : 'approved' ?>" data-lead-id="<?= (int)$l['id'] ?>">
      <div class="ra-head">
        <strong><?= e($l['name']) ?></strong>
        <span class="muted small"><?= e($l['created_at']) ?> UTC</span>
        <select data-lead-status aria-label="Status">
          <?php foreach (['new', 'contacted', 'won', 'closed'] as $s): ?><option value="<?= $s ?>" <?= $l['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?>
        </select>
      </div>
      <p class="small">
        <?php if ($l['phone']): ?><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $l['phone'])) ?>"><?= e($l['phone']) ?></a> · <a href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
        <?php if ($l['email']): ?> · <a href="mailto:<?= e($l['email']) ?>?subject=<?= rawurlencode('Re: your enquiry to ' . $site['name']) ?>"><?= e($l['email']) ?></a><?php endif; ?>
      </p>
      <?php foreach ($d as $k => $v): ?><p class="small"><strong><?= e($k) ?>:</strong> <?= e($v) ?></p><?php endforeach; ?>
      <?php if ($l['message']): ?><p><?= nl2br(e($l['message'])) ?></p><?php endif; ?>
      <form class="ra-reply" data-lead-note><textarea name="note" rows="1" placeholder="Private note…" maxlength="2000"><?= e($l['note']) ?></textarea><button class="btn-sm">Save note</button></form>
    </div>
  <?php endforeach; ?>
</div>

<form class="panel" data-feature-config="leads">
  <h2>Form settings</h2>
  <label>Intro text <textarea name="intro" rows="2" maxlength="500" placeholder="e.g. Planning an event? Tell us what you need."><?= e($cfg['intro'] ?? '') ?></textarea></label>
  <label>Button text <input name="button" maxlength="40" value="<?= e($cfg['button'] ?? '') ?>" placeholder="Send enquiry"></label>
  <?php if ($custom): ?>
    <label>Custom fields — one per line: <code>Label | text/select/date | required/optional | option1, option2</code>
      <textarea name="fields_text" rows="4" class="json-input" placeholder="Party size | select | required | 2, 4, 6, 8+&#10;Preferred date | date | optional"><?= e($fieldsText) ?></textarea>
    </label>
  <?php else: ?>
    <div class="locked-hint"><?= icon('lock') ?> Add your own questions (party size, dates, budget…) with <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
  <div class="form-actions"><button class="btn btn-primary">Save form</button><span class="form-msg" role="status"></span></div>
</form>
