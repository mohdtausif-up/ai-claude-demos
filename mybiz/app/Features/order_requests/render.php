<?php /** @var array $data @var array $site */ $s = $data['s']; ?>
<form class="card lead-form order-form" method="post" action="/<?= e($site['slug']) ?>/order-request">
  <div class="card-body">
    <?php if ($s['intro']): ?><p><?= nl2br(e($s['intro'])) ?></p><?php endif; ?>
    <?php if ($data['items']): ?>
      <fieldset class="order-items">
        <legend>Choose items</legend>
        <?php foreach ($data['items'] as $id => $it): ?>
          <label class="order-item">
            <span><?= e($it['title']) ?><?= $it['price'] !== null && $it['price'] !== '' ? ' <span class="muted">· ' . e($it['price']) . '</span>' : '' ?></span>
            <input type="number" name="catalog[<?= (int)$id ?>]" min="0" max="99" value="0" inputmode="numeric" aria-label="Quantity of <?= e($it['title']) ?>">
          </label>
        <?php endforeach; ?>
      </fieldset>
    <?php endif; ?>
    <label>Anything else? <textarea name="items_text" rows="2" maxlength="1500" placeholder="One per line, e.g. 2 x Masala chai"></textarea></label>
    <div class="grid-2">
      <label>Name * <input name="name" maxlength="100" required autocomplete="name"></label>
      <label>Phone * <input name="phone" maxlength="40" required inputmode="tel" autocomplete="tel"></label>
    </div>
    <label>Email (optional) <input type="email" name="email" maxlength="190" autocomplete="email"></label>
    <?php if ($s['pickup']): ?>
      <label>Pickup time (optional) <input type="datetime-local" name="pickup_at" min="<?= e($data['min_pickup']) ?>" max="<?= e($data['max_pickup']) ?>"></label>
    <?php endif; ?>
    <label>Notes <textarea name="notes" rows="2" maxlength="1000" placeholder="Allergies, customisation…"></textarea></label>
    <label class="hp" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
    <button class="btn btn-primary" type="submit" <?= $data['interactive'] ? '' : 'disabled' ?>><?= e($s['cta']) ?></button>
    
    <p class="fine">No payment is taken here. You'll get a reference code (OR-…) to track this request on <a href="<?= e($data['track_url']) ?>">the order status page</a>.</p>
  </div>
</form>
