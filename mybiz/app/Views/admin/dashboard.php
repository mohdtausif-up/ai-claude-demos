<?php $max = max(1, max($signups)); ?>
<h1>Dashboard</h1>
<div class="kpis">
  <?php foreach ($kpi as $label => $v): ?>
    <div class="stat"><span class="stat-num"><?= e(is_numeric($v) ? number_format((float)$v, is_float($v + 0) && floor((float)$v) != (float)$v ? 1 : 0) : $v) ?></span><span class="stat-label"><?= e($label) ?></span></div>
  <?php endforeach; ?>
</div>
<div class="grid-2 gap">
  <section class="panel">
    <h2>Sign-ups (30 days)</h2>
    <div class="bars" role="img" aria-label="Daily sign-ups for the last 30 days">
      <?php foreach ($signups as $d => $n): ?><span class="bar" style="height: <?= max(2, (int)round($n / $max * 100)) ?>%" title="<?= e($d) ?>: <?= (int)$n ?>"></span><?php endforeach; ?>
    </div>
  </section>
  <section class="panel">
    <h2>Sites by category</h2>
    <table class="tbl small"><?php foreach ($byCategory as $c): ?><tr><td><?= e($c['name']) ?></td><td class="num"><?= (int)$c['n'] ?></td></tr><?php endforeach; ?></table>
  </section>
</div>
<section class="panel">
  <h2>Newest sites</h2>
  <div class="table-wrap">
    <table class="tbl">
      <thead><tr><th>Site</th><th>Owner</th><th>Status</th><th>Created</th></tr></thead>
      <?php foreach ($recent as $s): ?>
        <tr><td><a href="/admin/sites/<?= (int)$s['id'] ?>"><?= e($s['name']) ?></a> <span class="muted small">/<?= e($s['slug']) ?></span></td><td><?= e($s['email']) ?></td><td><span class="pill pill-<?= e($s['status']) ?>"><?= e($s['status']) ?></span></td><td class="small"><?= e($s['created_at']) ?></td></tr>
      <?php endforeach; ?>
    </table>
  </div>
</section>
