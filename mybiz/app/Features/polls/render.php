<?php /** @var array $data */ ?>
<div class="polls">
  <?php foreach ($data['polls'] as $p): $total = array_sum($p['results']); ?>
    <form class="card poll<?= $p['closed'] ? ' is-closed' : '' ?>" data-poll="<?= (int)$p['id'] ?>">
      <div class="card-body">
        <h3 class="card-title"><?= e($p['question']) ?></h3>
        <?php foreach ($p['options'] as $i => $o): $pct = $total ? round($p['results'][$i] / $total * 100) : 0; ?>
          <label class="poll-opt" style="--p: <?= $pct ?>%">
            <input type="radio" name="option" value="<?= $i ?>" <?= $p['closed'] || !$data['interactive'] ? 'disabled' : '' ?>>
            <span class="poll-label"><?= e($o) ?></span><span class="poll-pct" data-pct="<?= $i ?>"><?= $pct ?>%</span>
          </label>
        <?php endforeach; ?>
        <p class="fine" data-poll-total><?= (int)$total ?> vote<?= $total === 1 ? '' : 's' ?><?= $p['closed'] ? ' · voting closed' : '' ?></p>
        <?php if (!$p['closed']): ?><button class="btn btn-sm" <?= $data['interactive'] ? '' : 'disabled' ?>>Vote</button><?php endif; ?>
      </div>
    </form>
  <?php endforeach; ?>
</div>
