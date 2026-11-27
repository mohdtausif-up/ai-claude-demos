<?php /** @var array $data @var array $site */
$appNames = ['zomato' => 'Order on Zomato', 'swiggy' => 'Order on Swiggy', 'ubereats' => 'Order on Uber Eats', 'doordash' => 'Order on DoorDash', 'other' => 'Order online'];
?>
<?php if ($data['cut']): ?>
  <p class="cutoff <?= $data['cut']['open'] ? 'is-open' : 'is-closed' ?>"><?= icon('clock') ?> <?= e($data['cut']['text']) ?></p>
<?php endif; ?>
<div class="delivery card">
  <div class="card-body">
    <dl class="delivery-facts">
      <?php if ($data['fee'] !== ''): ?><div><dt>Delivery fee</dt><dd><?= e(is_numeric($data['fee']) ? ((float)$data['fee'] == 0 ? 'Free' : money((string)$data['fee'], $site)) : $data['fee']) ?></dd></div><?php endif; ?>
      <?php if ($data['min_order'] !== ''): ?><div><dt>Minimum order</dt><dd><?= e(is_numeric($data['min_order']) ? money((string)$data['min_order'], $site) : $data['min_order']) ?></dd></div><?php endif; ?>
      <?php if ($data['free_above'] !== ''): ?><div><dt>Free delivery above</dt><dd><?= e(is_numeric($data['free_above']) ? money((string)$data['free_above'], $site) : $data['free_above']) ?></dd></div><?php endif; ?>
    </dl>
    <?php if ($data['areas']): ?>
      <p class="meta"><strong>We deliver to:</strong></p>
      <div class="tags"><?php foreach ($data['areas'] as $a): ?><span class="tag"><?= e($a) ?></span><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($data['note']): ?><p class="card-text"><?= nl2br(e($data['note'])) ?></p><?php endif; ?>
    <?php if ($data['apps']): ?>
      <div class="contact-actions">
        <?php foreach ($data['apps'] as $k => $u): ?><a class="btn" href="<?= e($u) ?>" target="_blank" rel="noopener" data-track="link"><?= icon('bag') ?> <?= e($appNames[$k] ?? 'Order online') ?></a><?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
