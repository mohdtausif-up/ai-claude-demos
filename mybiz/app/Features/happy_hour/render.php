<?php /** @var array $data */ $d = $data; $on = $d['state'] === 'on'; ?>
<div class="card hh-card" data-happy-hour data-state="<?= e($d['state']) ?>" data-until="<?= e($d['target_iso']) ?>">
  <div class="card-body">
    <h3 class="card-title"><?= e($d['title']) ?><?= $on ? ' · <span class="badge">Open now</span>' : '' ?></h3>
    <p>
      <?= $on ? 'Ends in ' : 'Starts in ' ?>
      <strong data-hh-countdown><?= e(\App\Services\CategoryModules::duration((int)$d['seconds'])) ?></strong>
      <?= $on ? '' : ' (' . e($d['target_text']) . ')' ?>
    </p>
    <?php if ($d['note'] !== ''): ?><p><?= e($d['note']) ?></p><?php endif; ?>
  </div>
</div>
