<?php /** @var array $data */ ?>
<div class="cards offers">
  <?php foreach ($data['offers'] as $o): ?>
    <article class="card offer">
      <?php if ($o['image']): ?><img class="card-img" src="<?= e($o['image']) ?>" alt="<?= e($o['title']) ?>" loading="lazy" decoding="async"><?php endif; ?>
      <div class="card-body">
        <span class="badge badge-offer">Offer</span>
        <h3 class="card-title"><?= e($o['title']) ?></h3>
        <?php if ($o['description']): ?><p class="card-text"><?= nl2br(e($o['description'])) ?></p><?php endif; ?>
        <?php if ($o['ends_ts']): ?>
          <p class="countdown" data-countdown="<?= (int)$o['ends_ts'] ?>"><?= icon('clock') ?> Ends <?= e((new DateTimeImmutable($o['ends_at']))->format('D j M, g:i A')) ?></p>
        <?php endif; ?>
        <?php if ($o['code'] !== ''): ?>
          <div class="claim" data-claim="<?= (int)$o['id'] ?>">
            <button type="button" class="btn btn-primary" data-claim-btn <?= $data['preview'] ? 'disabled' : '' ?>>Get coupon code</button>
            <code class="claim-code" hidden></code>
            <span class="fine" data-claims><?= (int)$o['claims'] > 0 ? (int)$o['claims'] . ' claimed' : '' ?></span>
          </div>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>
