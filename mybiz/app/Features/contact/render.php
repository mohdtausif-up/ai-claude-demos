<?php /** @var array $data @var array $site */ ?>
<div class="locations">
  <?php foreach ($data['locations'] as $loc): ?>
    <div class="location card">
      <?php if ($loc['map_embed']): ?>
        <iframe class="map" src="<?= e($loc['map_embed']) ?>" loading="lazy" title="Map of <?= e($loc['label'] ?: $site['name']) ?>" referrerpolicy="no-referrer-when-downgrade"></iframe>
      <?php endif; ?>
      <div class="card-body">
        <?php if ($loc['label'] && count($data['locations']) > 1): ?><h3 class="card-title"><?= e($loc['label']) ?></h3><?php endif; ?>
        <?php if ($loc['address']): ?><p class="meta"><?= icon('pin') ?> <?= nl2br(e($loc['address'])) ?></p><?php endif; ?>
        <div class="contact-actions">
          <?php if ($loc['tel']): ?><a class="btn" href="tel:<?= e($loc['tel']) ?>" data-track="call"><?= icon('phone') ?> <?= e($loc['phone']) ?></a><?php endif; ?>
          <?php if ($loc['wa']): ?><a class="btn" href="https://wa.me/<?= e($loc['wa']) ?>" target="_blank" rel="noopener" data-track="whatsapp"><?= icon('chat') ?> WhatsApp</a><?php endif; ?>
          <?php if ($loc['email']): ?><a class="btn" href="mailto:<?= e($loc['email']) ?>" data-track="email"><?= icon('mail') ?> Email</a><?php endif; ?>
          <?php if ($loc['directions']): ?><a class="btn" href="<?= e($loc['directions']) ?>" target="_blank" rel="noopener" data-track="directions"><?= icon('nav') ?> Directions</a><?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
