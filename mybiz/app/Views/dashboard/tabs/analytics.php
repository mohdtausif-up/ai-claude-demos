<?php
/** @var array $stats @var int $statsDays @var int $maxDays @var bool $clicksAllowed */
$max = max(1, max($stats['daily'] ?: [1]));
$clickLabels = ['call' => 'Calls', 'whatsapp' => 'WhatsApp', 'directions' => 'Directions', 'link' => 'Link clicks', 'share' => 'Shares', 'email' => 'Emails'];
?>
<div class="panel">
  <div class="collection-head">
    <h2>Analytics</h2>
    <form class="inline-form" method="get">
      <input type="hidden" name="tab" value="analytics">
      <label class="small">Range
        <select name="days" data-autosubmit>
          <?php foreach ([7, 30, 90, 365] as $d): if ($d > $maxDays) continue; ?>
            <option value="<?= $d ?>" <?= $d === $statsDays ? 'selected' : '' ?>>Last <?= $d ?> days</option>
          <?php endforeach; ?>
        </select>
      </label>
    </form>
  </div>
  <div class="stat-tiles">
    <div class="stat"><span class="stat-num"><?= number_format($stats['views']) ?></span><span class="stat-label">Page views</span></div>
    <div class="stat"><span class="stat-num"><?= number_format($stats['uniques']) ?></span><span class="stat-label">Unique visitors (daily)</span></div>
    <?php if ($clicksAllowed): ?>
      <?php $actions = ($stats['clicks']['call'] ?? 0) + ($stats['clicks']['whatsapp'] ?? 0) + ($stats['clicks']['directions'] ?? 0); ?>
      <div class="stat"><span class="stat-num"><?= number_format($actions) ?></span><span class="stat-label">Call / WhatsApp / Directions taps</span></div>
      <div class="stat"><span class="stat-num"><?= $stats['views'] ? round($actions / $stats['views'] * 100, 1) : 0 ?>%</span><span class="stat-label">Click-to-action rate</span></div>
    <?php endif; ?>
  </div>

  <h3>Views per day</h3>
  <div class="bars" role="img" aria-label="Daily page views for the last <?= (int)$statsDays ?> days">
    <?php foreach ($stats['daily'] as $day => $n): ?>
      <span class="bar" style="height: <?= max(2, (int)round($n / $max * 100)) ?>%" title="<?= e($day) ?>: <?= (int)$n ?> views"></span>
    <?php endforeach; ?>
  </div>

  <div class="grid-2 gap">
    <div>
      <h3>Where visitors come from</h3>
      <?php if (!$stats['sources']): ?><p class="muted small">No data yet.</p><?php endif; ?>
      <table class="tbl small">
        <?php foreach ($stats['sources'] as $s): ?><tr><td><?= e($s['src']) ?></td><td class="num"><?= (int)$s['c'] ?></td></tr><?php endforeach; ?>
      </table>
      <p class="small muted">Tip: links from your QR code carry <code>?src=qr</code> so scans show up here.</p>
    </div>
    <div>
      <h3>Devices</h3>
      <table class="tbl small">
        <?php foreach ($stats['devices'] as $d): ?><tr><td><?= e(ucfirst((string)$d['device'])) ?></td><td class="num"><?= (int)$d['c'] ?></td></tr><?php endforeach; ?>
      </table>
    </div>
  </div>

  <h3>Actions</h3>
  <?php if ($clicksAllowed): ?>
    <div class="grid-2 gap">
      <table class="tbl small">
        <?php foreach ($clickLabels as $k => $l): ?><tr><td><?= e($l) ?></td><td class="num"><?= (int)($stats['clicks'][$k] ?? 0) ?></td></tr><?php endforeach; ?>
      </table>
      <div>
        <h3 style="margin-top:0">Top link buttons</h3>
        <?php if (!$topLinks): ?><p class="muted small">No link clicks yet.</p><?php endif; ?>
        <table class="tbl small"><?php foreach ($topLinks as $l): ?><tr><td><?= e($l['label']) ?></td><td class="num"><?= (int)$l['c'] ?></td></tr><?php endforeach; ?></table>
      </div>
    </div>

    <h3>When visitors come (your time zone)</h3>
    <?php $hmMax = max(1, max(array_map('max', $heatmap))); $dn = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']; ?>
    <div class="table-wrap">
      <table class="heatmap" aria-label="Page views by weekday and hour">
        <thead><tr><th></th><?php for ($h = 0; $h < 24; $h++): ?><th scope="col"><?= $h % 3 === 0 ? $h : '' ?></th><?php endfor; ?></tr></thead>
        <?php foreach ($heatmap as $d => $hours): ?>
          <tr><th scope="row"><?= $dn[$d] ?></th>
            <?php foreach ($hours as $h => $n): ?><td style="--a: <?= round($n / $hmMax, 2) ?>" title="<?= $dn[$d] ?> <?= $h ?>:00 — <?= (int)$n ?> views"></td><?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>

    <?php if ($monthly): $mm = max(1, max($monthly)); ?>
      <h3>Last 12 months</h3>
      <div class="bars bars-labelled" role="img" aria-label="Monthly page views for the last 12 months">
        <?php foreach ($monthly as $m => $n): ?><span class="bar" style="height: <?= max(2, (int)round($n / $mm * 100)) ?>%" title="<?= e($m) ?>: <?= (int)$n ?> views"><i><?= e(substr($m, 5)) ?></i></span><?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($stats['campaigns'])): ?>
      <h3>Campaigns (UTM links)</h3>
      <table class="tbl small"><thead><tr><th>Campaign</th><th class="num">Views</th><th class="num">Customer taps</th></tr></thead>
        <?php foreach ($stats['campaigns'] as $cp): ?><tr><td><?= e($cp['campaign']) ?></td><td class="num"><?= (int)$cp['views'] ?></td><td class="num"><?= (int)$cp['actions'] ?></td></tr><?php endforeach; ?>
      </table>
    <?php endif; ?>
    <?php if ($exportAllowed): ?><p><a class="btn-sm" href="/dashboard/sites/<?= (int)$site['id'] ?>/analytics.csv">Export daily stats (CSV)</a></p><?php endif; ?>
  <?php else: ?>
    <div class="locked-hint"><?= icon('lock') ?> See how many people tap Call, WhatsApp and Directions — plus 12 months of history — with <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
</div>
