<?php /** @var array $site, $enabled, $publicKey */ ?>
<article class="growth-page" data-growth="alerts" data-slug="<?= e($site['slug']) ?>" data-vapid="<?= e($publicKey) ?>">
  <h1><?= e($site['name']) ?> alerts</h1>
  <?php if (!$enabled): ?>
    <p class="muted">Alerts are not available for this page.</p>
  <?php else: ?>
    <p class="lead">Get a notification on this device when <?= e($site['name']) ?> posts a new offer or event.</p>
    <p>
      <button type="button" class="btn btn-primary" data-push-on>Turn on alerts</button>
      <button type="button" class="btn" data-push-off>Turn off</button>
    </p>
    <p class="fine">We only send alerts from this business. You can turn them off here or in your browser settings at any time.</p>
    <p data-push-status aria-live="polite"></p>
  <?php endif; ?>
</article>
<script src="<?= asset('js/growth.js') ?>" defer></script>
