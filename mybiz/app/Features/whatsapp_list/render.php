<?php /** @var array $data */ ?>
<div class="card cat-wa-list" data-cat-wa data-digits="<?= e($data['digits']) ?>">
  <div class="card-body">
    <p class="fine">Tick what you want, add quantities, then send the list to us on WhatsApp.</p>
    <ul class="cat-wa-items" style="list-style:none;padding:0">
      <?php foreach ($data['items'] as $i => $title): ?>
        <li>
          <label><input type="checkbox" data-wa-item value="<?= e($title) ?>"> <?= e($title) ?></label>
          <input type="text" data-wa-qty maxlength="12" placeholder="Qty" aria-label="Quantity for <?= e($title) ?>" style="width:6rem">
        </li>
      <?php endforeach; ?>
    </ul>
    <label>Note (optional) <input type="text" data-wa-note maxlength="300"></label>
    <p>
      <a class="btn btn-primary" data-wa-send href="<?= e($data['fallback']) ?>" target="_blank" rel="noopener">Send my list on WhatsApp</a>
    </p>
  </div>
</div>
