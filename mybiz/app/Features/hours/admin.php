<?php
use App\Core\DB;
use App\Services\Hours;
/** @var array $site @var array $ent */
$week = [];
foreach (DB::all('SELECT * FROM opening_hours WHERE site_id = ?', [$site['id']]) as $r) {
    $week[(int)$r['weekday']] = $r;
}
$specialAllowed = !empty($ent['limits']['special_days']);
$special = $specialAllowed ? DB::all('SELECT * FROM special_days WHERE site_id = ? AND day >= CURDATE() - INTERVAL 1 DAY ORDER BY day', [$site['id']]) : [];
?>
<form class="panel" data-hours-form>
  <h2>Opening hours</h2>
  <p class="muted">Times are in your site's time zone (<?= e($site['timezone']) ?>). Closing time earlier than opening time means open past midnight.</p>
  <table class="hours-edit">
    <thead><tr><th>Day</th><th>Opens</th><th>Closes</th><th>Closed</th></tr></thead>
    <tbody>
      <?php foreach (Hours::DAYS as $n => $day): $r = $week[$n] ?? ['opens' => '09:00', 'closes' => '18:00', 'is_closed' => 0]; ?>
        <tr data-day="<?= $n ?>">
          <th scope="row"><?= e($day) ?></th>
          <td><input type="time" name="opens" value="<?= e(substr((string)$r['opens'], 0, 5)) ?>" aria-label="<?= e($day) ?> opens"></td>
          <td><input type="time" name="closes" value="<?= e(substr((string)$r['closes'], 0, 5)) ?>" aria-label="<?= e($day) ?> closes"></td>
          <td><input type="checkbox" name="is_closed" <?= $r['is_closed'] ? 'checked' : '' ?> aria-label="<?= e($day) ?> closed"></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <h3>Holidays &amp; special days</h3>
  <?php if ($specialAllowed): ?>
    <div data-special-list>
      <?php foreach ($special as $s): ?>
        <div class="special-row">
          <input type="date" name="day" value="<?= e($s['day']) ?>" aria-label="Date">
          <input name="label" value="<?= e($s['label']) ?>" placeholder="e.g. Diwali" maxlength="100" aria-label="Label">
          <input type="time" name="opens" value="<?= e(substr((string)$s['opens'], 0, 5)) ?>" aria-label="Opens">
          <input type="time" name="closes" value="<?= e(substr((string)$s['closes'], 0, 5)) ?>" aria-label="Closes">
          <label class="inline"><input type="checkbox" name="is_closed" <?= $s['is_closed'] ? 'checked' : '' ?>> Closed</label>
          <button type="button" class="btn-sm btn-ghost" data-remove-row aria-label="Remove">✕</button>
        </div>
      <?php endforeach; ?>
    </div>
    <template data-special-template>
      <div class="special-row">
        <input type="date" name="day" aria-label="Date">
        <input name="label" placeholder="e.g. Diwali" maxlength="100" aria-label="Label">
        <input type="time" name="opens" aria-label="Opens">
        <input type="time" name="closes" aria-label="Closes">
        <label class="inline"><input type="checkbox" name="is_closed" checked> Closed</label>
        <button type="button" class="btn-sm btn-ghost" data-remove-row aria-label="Remove">✕</button>
      </div>
    </template>
    <button type="button" class="btn-sm" data-add-special>+ Add special day</button>
  <?php else: ?>
    <div class="locked-hint"><?= icon('lock') ?> Holiday and special-day hours are available on <a href="/plans">Premium</a>.</div>
  <?php endif; ?>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Save hours</button><span class="form-msg" role="status"></span></div>
</form>
