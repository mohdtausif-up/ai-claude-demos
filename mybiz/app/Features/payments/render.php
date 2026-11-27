<?php /** @var array $data */ ?>
<div class="card payments">
  <div class="card-body">
    <?php if ($data['note']): ?><p><?= nl2br(e($data['note'])) ?></p><?php endif; ?>
    <div class="contact-actions">
      <?php foreach ($data['links'] as $l): ?>
        <a class="btn <?= $l['type'] === 'upi' ? 'btn-primary' : '' ?>" href="<?= e($l['url']) ?>" <?= $l['type'] !== 'upi' ? 'target="_blank" rel="noopener"' : '' ?> data-track="link"><?= icon('bag') ?> <?= e($l['label']) ?></a>
      <?php endforeach; ?>
    </div>
    <?php if ($data['upiQr']): ?>
      <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>
      <div class="upi-qr">
        <div data-upi-qr="<?= e($data['upiQr']) ?>" aria-label="UPI QR code"></div>
        <p class="fine">Scan with any UPI app · <code><?= e($data['upi']) ?></code></p>
      </div>
    <?php endif; ?>
    <?php if ($data['gifts']): ?>
      <h3 class="cat-title">🎁 Gift cards</h3>
      <div class="gift-grid">
        <?php foreach ($data['gifts'] as $g): ?>
          <a class="gift card" href="<?= e($g['url']) ?>" data-track="link"><span>Gift card</span><strong><?= e($g['label']) ?></strong></a>
        <?php endforeach; ?>
      </div>
      <p class="fine">After paying, send us your payment reference on WhatsApp and we'll send the gift card.</p>
    <?php endif; ?>
  </div>
</div>
