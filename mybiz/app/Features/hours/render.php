<?php
use App\Services\Hours;
/** @var array $data */
?>
<div class="hours card">
  <div class="card-body">
    <?php if ($data['status']): ?>
      <p class="open-badge <?= $data['status']['open'] ? ($data['status']['closing_soon'] ? 'is-soon' : 'is-open') : 'is-closed' ?>">
        <span class="dot"></span><?= e($data['status']['label']) ?>
      </p>
    <?php endif; ?>
    <table class="hours-table">
      <?php foreach (Hours::DAYS as $n => $day): $r = $data['week'][$n] ?? null; ?>
        <tr<?= $n === $data['today'] ? ' class="is-today"' : '' ?>>
          <th scope="row"><?= e($day) ?></th>
          <td><?= (!$r || $r['is_closed']) ? 'Closed' : e(Hours::fmt($r['opens']) . ' – ' . Hours::fmt($r['closes'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
    <?php if ($data['special']): ?>
      <h3 class="cat-title">Special hours</h3>
      <ul class="special-days">
        <?php foreach ($data['special'] as $s): ?>
          <li><strong><?= e((new DateTimeImmutable($s['day']))->format('D, j M')) ?></strong>
            <?= $s['label'] ? '· ' . e($s['label']) : '' ?> —
            <?= $s['is_closed'] ? 'Closed' : e(Hours::fmt($s['opens']) . ' – ' . Hours::fmt($s['closes'])) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>
