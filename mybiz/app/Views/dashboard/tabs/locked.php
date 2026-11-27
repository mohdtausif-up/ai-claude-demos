<div class="locked-panel">
  <?= icon('lock', 'ico ico-xl') ?>
  <?php if ($status === 'locked'): ?>
    <h2><?= e($label) ?> — <?= e(t('locked.title')) ?></h2>
    <p><?= e(t('locked.body', ['feature' => $label])) ?></p>
    <?php if (!empty($feature['description'])): ?><p class="muted"><?= e($feature['description']) ?></p><?php endif; ?>
    <?= view('contact/cta', ['plan' => '', 'feature' => (string)($feature['key'] ?? ''), 'label' => 'Contact us to unlock ' . $label], null) ?>
  <?php else: ?>
    <h2><?= e($label) ?> is turned off</h2>
    <p><?= e(t('disabled.body', ['feature' => $label])) ?></p>
  <?php endif; ?>
</div>
