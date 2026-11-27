<?php /** @var array $data */ ?>
<ul class="amenity-list">
  <?php foreach ($data['items'] as $a): ?>
    <li class="card"><span aria-hidden="true"><?= e($a['icon']) ?></span> <?= e($a['title']) ?></li>
  <?php endforeach; ?>
</ul>
