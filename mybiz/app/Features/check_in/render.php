<?php /** @var array $data */ ?>
<div class="grid-2">
  <?php if ($data['checkin'] !== ''): ?><div class="card"><div class="card-body"><p class="fine">Check-in</p><p><strong><?= e($data['checkin']) ?></strong></p></div></div><?php endif; ?>
  <?php if ($data['checkout'] !== ''): ?><div class="card"><div class="card-body"><p class="fine">Check-out</p><p><strong><?= e($data['checkout']) ?></strong></p></div></div><?php endif; ?>
</div>
<?php if ($data['rules']): ?>
  <h3>House rules</h3>
  <ul><?php foreach ($data['rules'] as $rule): ?><li><?= e($rule) ?></li><?php endforeach; ?></ul>
<?php endif; ?>
