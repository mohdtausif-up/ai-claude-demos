<?php /** @var array $site @var ?array $order @var string $ref @var ?string $error @var int $new @var array $labels @var array $steps */
$track = '/' . $site['slug'] . '/order-status';
$stepIndex = $order ? array_search($order['status'], $steps, true) : false;
?>
<div class="order-page" style="max-width:560px">
  <p class="muted"><a href="/<?= e($site['slug']) ?>">← <?= e($site['name']) ?></a></p>
  <h1>Track your order</h1>
  <?php if ($new && $ref !== ''): ?>
    <div class="alert alert-ok">Request received. Your reference is <strong><?= e($ref) ?></strong>. Keep it with the phone number or email you ordered with.</div>
  <?php endif; ?>
  <?php if ($error): ?><div class="alert alert-err"><?= e($error) ?></div><?php endif; ?>

  <?php if ($order): ?>
    <section class="panel">
      <h2><?= e($order['ref']) ?></h2>
      <ol class="order-steps" aria-label="Progress">
        <?php foreach ($steps as $i => $st): $done = $stepIndex !== false && $i <= $stepIndex && $order['status'] !== 'cancelled'; ?>
          <li class="<?= $done ? 'is-done' : '' ?><?= $order['status'] === $st ? ' is-current' : '' ?>"><?= e($labels[$st]) ?></li>
        <?php endforeach; ?>
      </ol>
      <?php if ($order['status'] === 'cancelled'): ?><p><strong>Cancelled.</strong></p><?php endif; ?>
      <p><?= e(\App\Services\Orders::customerMessage((string)$order['status'])) ?></p>
      <?php if ($order['owner_note']): ?><p class="muted">Message from <?= e($site['name']) ?>: <?= nl2br(e($order['owner_note'])) ?></p><?php endif; ?>
      <h3>Items</h3>
      <p><?= e(\App\Services\Orders::describeItems(jdecode($order['items'], []))) ?></p>
      <?php if ($order['pickup_at']): ?><p class="muted">Pickup requested: <?= e($order['pickup_at']) ?> UTC</p><?php endif; ?>
      <p class="fine">Requested <?= e(substr((string)$order['created_at'], 0, 16)) ?> UTC</p>
    </section>
  <?php endif; ?>

  <form class="card" method="post" action="<?= e($track) ?>">
    <div class="card-body">
      <label>Reference <input name="ref" value="<?= e($ref) ?>" placeholder="OR-XXXXXXXX" maxlength="20" required autocomplete="off"></label>
      <label>Phone or email you ordered with <input name="contact" maxlength="190" required autocomplete="off"></label>
      <button class="btn btn-primary" type="submit">Check status</button>
    </div>
  </form>
</div>
