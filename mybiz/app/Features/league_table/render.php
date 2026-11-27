<?php /** @var array $data */ ?>
<?php foreach ($data['tables'] as $i => $t): ?>
  <?php if ($i === 0): ?>
    <h3>Season <?= e($t['season']) ?></h3>
  <?php else: ?>
    <details><summary>Season <?= e($t['season']) ?></summary>
  <?php endif; ?>
  <div class="table-scroll">
    <table class="league">
      <thead><tr><th scope="col">Pos</th><th scope="col">Team</th><th scope="col">P</th><th scope="col">W</th><th scope="col">D</th><th scope="col">L</th><th scope="col">Pts</th></tr></thead>
      <tbody>
        <?php foreach ($t['rows'] as $r): ?>
          <tr>
            <td><?= (int)$r['position'] ?></td>
            <th scope="row"><?= e($r['team']) ?></th>
            <td><?= (int)$r['played'] ?></td><td><?= (int)$r['won'] ?></td><td><?= (int)$r['drawn'] ?></td><td><?= (int)$r['lost'] ?></td>
            <td><strong><?= (int)$r['points'] ?></strong></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($i > 0): ?></details><?php endif; ?>
<?php endforeach; ?>
