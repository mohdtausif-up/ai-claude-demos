<?php /** @var array $data */ ?>
<link rel="stylesheet" href="/assets/css/cat-modules.css">
<ul class="badge-list">
  <?php foreach ($data['badges'] as $b): ?>
    <li class="badge-item"><?= icon('badge') ?><span><?= e($b['label']) ?></span></li>
  <?php endforeach; ?>
</ul>
<p class="fine">These are the business's own statements. BizPage does not verify them.</p>
