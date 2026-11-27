<?php
$pct = fn($a, $b) => $b ? round($a / $b * 100) . '%' : '—';
$mm = max(1, max($mrr));
?>
<div class="collection-head">
  <h1>Platform analytics</h1>
  <form method="get" class="inline-form"><select name="days" data-autosubmit aria-label="Window"><?php foreach ([7, 30, 90, 365] as $d): ?><option value="<?= $d ?>" <?= $d === $days ? 'selected' : '' ?>>Last <?= $d ?> days</option><?php endforeach; ?></select></form>
</div>

<section class="panel">
  <h2>Sign-up funnel (owners who joined in the last <?= (int)$days ?> days)</h2>
  <div class="funnel">
    <?php foreach ([['Signed up', $signups], ['Created a site', $created], ['Published', $published], ['Paid', $paid]] as $i => [$label, $n]): ?>
      <div class="funnel-step" style="--w: <?= $signups ? max(6, round($n / $signups * 100)) : 6 ?>%">
        <span class="funnel-bar"></span><strong><?= (int)$n ?></strong> <?= e($label) ?> <span class="muted small"><?= $i ? $pct($n, $signups) : '' ?></span>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="small muted">PRD targets: signup → published ≥ 60% · median time to publish &lt; 10 min (average here: <?= $ttp !== null ? (int)$ttp . ' min' : '—' ?>) · free → paid 4–6%.</p>
</section>

<div class="grid-2 gap">
  <section class="panel">
    <h2>Churn (<?= (int)$days ?> days)</h2>
    <p class="stat-num"><?= $pct($churned, $activeStart) ?></p>
    <p class="small muted"><?= (int)$churned ?> of <?= (int)$activeStart ?> paid subscriptions that existed at the start of the window ended.</p>
  </section>
  <section class="panel">
    <h2>Revenue by month (paid invoices)</h2>
    <div class="bars bars-labelled" role="img" aria-label="Revenue per month for the last 12 months">
      <?php foreach ($mrr as $m => $v): ?><span class="bar" style="height: <?= max(2, (int)round($v / $mm * 100)) ?>%" title="<?= e($m) ?>: <?= e(number_format($v, 2)) ?>"><i><?= e(substr($m, 5)) ?></i></span><?php endforeach; ?>
    </div>
  </section>
</div>

<section class="panel">
  <h2>Feature adoption on published sites</h2>
  <p class="small muted"><?= (int)$tot['free'] ?> free and <?= (int)$tot['paid'] ?> paid published sites.</p>
  <div class="table-wrap">
    <table class="tbl small adoption">
      <thead><tr><th>Section</th><th>Free sites</th><th>Paid sites</th></tr></thead>
      <?php foreach ($adoption as $a): $f = $tot['free'] ? $a['free'] / $tot['free'] : 0; $p = $tot['paid'] ? $a['paid'] / $tot['paid'] : 0; ?>
        <tr><td><?= e($a['name']) ?></td>
          <td class="heat" style="--a: <?= round($f, 2) ?>"><?= round($f * 100) ?>%</td>
          <td class="heat" style="--a: <?= round($p, 2) ?>"><?= round($p * 100) ?>%</td></tr>
      <?php endforeach; ?>
    </table>
  </div>
</section>
