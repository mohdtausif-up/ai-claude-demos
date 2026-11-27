<?php /** @var array $data */ ?>
<p class="fine">Book through our listings on other sites:</p>
<ul>
  <?php foreach ($data['links'] as $l): ?>
    <li><a class="btn btn-ghost" href="<?= e($l['url']) ?>" target="_blank" rel="noopener nofollow"><?= e($l['label']) ?></a></li>
  <?php endforeach; ?>
</ul>
