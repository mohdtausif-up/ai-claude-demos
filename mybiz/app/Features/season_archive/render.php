<?php /** @var array $data */ ?>
<?php foreach ($data['seasons'] as $i => $s): ?>
  <details<?= $i === 0 ? ' open' : '' ?>>
    <summary><?= e($s['label']) ?> (<?= count($s['matches']) ?>)</summary>
    <ul>
      <?php foreach ($s['matches'] as $m): ?>
        <li>
          <span class="fine"><?= e($m['date']) ?><?= $m['competition'] !== '' ? ' · ' . e($m['competition']) : '' ?></span><br>
          <?= e($m['fixture']) ?><?= $m['score'] !== '' ? ' — <strong>' . e($m['score']) . '</strong>' : '' ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </details>
<?php endforeach; ?>
