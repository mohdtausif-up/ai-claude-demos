<?php
/** @var array $site @var array $ent @var array $revisions */
$revOn = ($ent['revisions']['status'] ?? '') === 'on';
$csvOn = ($ent['csv_import']['status'] ?? '') === 'on';
$dupOn = ($ent['duplicate_site']['status'] ?? '') === 'on';
$lock = fn(string $what) => '<div class="locked-hint">' . icon('lock') . ' ' . e($what) . ' is part of <a href="/plans">Premium</a>.</div>';
?>
<div class="panel" data-revisions>
  <div class="collection-head">
    <h2>Revision history</h2>
    <?php if ($revOn): ?><button type="button" class="btn btn-primary btn-sm" data-revision-create>Save restore point</button><?php endif; ?>
  </div>
  <?php if (!$revOn): ?>
    <?= $lock('Undo any change with automatic restore points') ?>
  <?php else: ?>
    <p class="muted small">A restore point is saved automatically every 10 minutes while you edit and whenever you publish. Restoring brings back your content and design (not reviews, enquiries or bookings).</p>
    <?php if (!$revisions): ?><p class="empty">No restore points yet.</p><?php endif; ?>
    <table class="tbl small">
      <?php foreach ($revisions as $r): ?>
        <tr><td><?= e($r['created_at']) ?> UTC</td><td><?= e($r['label']) ?></td><td class="num muted"><?= e(round($r['size'] / 1024)) ?> KB</td>
          <td><button type="button" class="btn-sm" data-revision-restore="<?= (int)$r['id'] ?>">Restore</button></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</div>

<div class="panel" data-csv-import>
  <h2>Catalog CSV import / export</h2>
  <?php if (!$csvOn): ?>
    <?= $lock('Bulk-import your menu or products from a spreadsheet') ?>
  <?php else: ?>
    <p class="muted small">Columns: <code>category, title, price, description, tags, available</code>. Tags are separated by <code>|</code>. Items with the same title are updated instead of duplicated. Plan limits apply.</p>
    <p><a class="btn-sm" href="/dashboard/sites/<?= (int)$site['id'] ?>/catalog.csv">Download current catalog (CSV)</a></p>
    <form class="inline-form" data-csv-form>
      <label>CSV file <input type="file" name="file" accept=".csv,text/csv" required></label>
      <button class="btn" name="mode" value="preview">Preview</button>
    </form>
    <div data-csv-result></div>
  <?php endif; ?>
</div>

<div class="panel">
  <h2>Duplicate this site</h2>
  <?php if (!$dupOn): ?>
    <?= $lock('Clone a site for a new branch or season') ?>
  <?php else: ?>
    <p class="muted small">Copies all content, design and settings into a new draft site. Reviews, enquiries and statistics are not copied.</p>
    <form class="inline-form" data-duplicate-form>
      <label>New name <input name="name" value="<?= e($site['name']) ?> (copy)" maxlength="120" required></label>
      <label>New link <span class="slug-input"><span class="slug-prefix"><?= e(parse_url(app_url(), PHP_URL_HOST)) ?>/</span><input name="slug" data-slug value="<?= e(substr($site['slug'], 0, 34)) ?>-2" maxlength="40" required></span></label>
      <button class="btn btn-primary">Duplicate</button>
      <span class="form-msg" role="status"></span>
      <p class="slug-status small" data-slug-status></p>
    </form>
  <?php endif; ?>
</div>
