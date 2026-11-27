<?php /** @var array $data */ ?>
<p class="fine">Guests at a table can scan its code to see the table number and open the menu.</p>
<div class="table-menu" data-table-menu hidden>
  <p class="card-title" data-table-label></p>
</div>
<ul class="table-codes">
  <?php foreach ($data['tables'] as $t): ?>
    <li data-table-code="<?= e($t['code']) ?>"><?= e($t['label']) ?></li>
  <?php endforeach; ?>
</ul>
