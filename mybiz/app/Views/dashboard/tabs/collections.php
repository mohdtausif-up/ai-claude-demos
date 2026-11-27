<?php
/** Generic, spec-driven editor for a feature's collections. @var array $collections @var array $feature @var array $featureEnt */
$writable = $featureEnt['status'] === 'on';
?>
<?php foreach ($collections as $col): $spec = $col['spec']; ?>
  <div class="panel collection" data-collection data-feature="<?= e($feature['key']) ?>" data-name="<?= e($spec['name']) ?>" data-writable="<?= $writable ? '1' : '0' ?>">
    <script type="application/json" data-spec><?= str_replace('</', '<\/', jencode([
        'label' => $spec['label'], 'fields' => $spec['fields'], 'title_field' => $spec['title_field'] ?? null,
        'subtitle_field' => $spec['subtitle_field'] ?? null, 'image_field' => $spec['image_field'] ?? null,
        'limit' => $col['limit'],
    ])) ?></script>
    <div class="collection-head">
      <h2><?= e($spec['label']) ?></h2>
      <span class="muted small" data-count><?= (int)$col['count'] ?> / <?= (int)$col['limit'] === -1 ? '∞' : (int)$col['limit'] ?></span>
      <?php if ($writable): ?><button type="button" class="btn btn-primary btn-sm" data-add>+ Add</button><?php endif; ?>
    </div>
    <ul class="item-list" data-list aria-live="polite"><li class="muted">Loading…</li></ul>
    <div class="limit-banner" data-limit-banner hidden>
      <?= icon('lock') ?> You've reached your plan's limit for <?= e(strtolower($spec['label'])) ?>. <a href="<?= e(\App\Services\ContactRequests::ctaUrl('', (string)$feature['key'])) ?>">Contact us</a> to add more.
    </div>
    <dialog class="dlg dlg-wide" data-item-dialog>
      <form class="dlg-body" data-item-form>
        <h2 data-dialog-title>Add</h2>
        <div data-fields></div>
        <p class="form-msg field-err" role="alert"></p>
        <div class="dlg-actions">
          <button type="button" class="btn" data-cancel>Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </dialog>
  </div>
<?php endforeach; ?>
